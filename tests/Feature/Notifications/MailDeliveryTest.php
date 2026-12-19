<?php

declare(strict_types=1);

use App\Enums\Notifications\DeliveryStatus;
use App\Models\Auth\User;
use App\Models\Notifications\MailDelivery;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

uses(RefreshDatabase::class);

/** Send mail through a transport that always fails. */
function breakMail(): void
{
    Mail::extend('broken', fn (): AbstractTransport => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Connection refused by smtp.test.');
        }

        public function __toString(): string
        {
            return 'broken://';
        }
    });
    config()->set('mail.mailers.broken', ['transport' => 'broken']);
    config()->set('mail.default', 'broken');
    resolve(MailManager::class)->purge('broken');
}

it('records a notification email that went, with the address masked', function (): void {
    $user = User::factory()->create(['email' => 'sam@example.com']);

    $user->notify(new VerifyEmail);

    $delivery = MailDelivery::query()->sole();
    expect($delivery->status)->toBe(DeliveryStatus::Delivered)
        ->and($delivery->recipient)->toBe('s***@example.com')
        ->and($delivery->event_key)->toBe('verify_email')
        ->and($delivery->user_id)->toBe($user->id)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->delivered_at)->not->toBeNull();
});

it('records a failed email once, and counts the retry that later gets it out', function (): void {
    $user = User::factory()->create(['email' => 'sam@example.com']);
    $notification = new VerifyEmail;
    $notification->id = (string) Str::uuid();
    breakMail();

    expect(fn () => $user->notify($notification))->toThrow(TransportException::class);

    expect(MailDelivery::query()->sole())
        ->status->toBe(DeliveryStatus::Failed)
        ->error->toContain('Connection refused')
        ->delivered_at->toBeNull();

    config()->set('mail.default', 'array');
    $user->notify($notification);

    expect(MailDelivery::query()->sole())
        ->status->toBe(DeliveryStatus::Delivered)
        ->attempts->toBe(2)
        ->error->toBeNull();
});

it('still sends the email when it cannot be recorded, and reports why', function (): void {
    $user = User::factory()->create();
    Exceptions::fake();
    Schema::drop('mail_deliveries');

    $user->notify(new VerifyEmail);

    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
    Exceptions::assertReported(QueryException::class);
});

/** Get a plain notification sent through the given channels. */
function plainNotification(array $channels): Illuminate\Notifications\Notification
{
    return new class($channels) extends Illuminate\Notifications\Notification
    {
        /** @param  list<string>  $channels */
        public function __construct(private readonly array $channels) {}

        /** @return list<string> */
        public function via(object $notifiable): array
        {
            return $this->channels;
        }

        public function toMail(object $notifiable): MailMessage
        {
            return new MailMessage()->subject('Hello')->line('Hello.');
        }
    };
}

it('masks every address of an email sent to people who are not members', function (): void {
    Notification::route('mail', ['ops@example.com' => 'Ops', 'alex@agent1o1.test' => 'Alex'])->notify(plainNotification(['mail']));

    expect(MailDelivery::query()->sole())
        ->recipient->toBe('o***@example.com, a***@agent1o1.test')
        ->user_id->toBeNull();
});

it('records nothing for notifications that are not emails', function (): void {
    $user = User::factory()->create();
    $inbox = new class
    {
        /** @var list<Illuminate\Notifications\Notification> */
        public array $received = [];

        public function send(object $notifiable, Illuminate\Notifications\Notification $notification): void
        {
            $this->received[] = $notification;
        }
    };
    Notification::extend('inbox-only', fn (): object => $inbox);

    $user->notify(plainNotification(['inbox-only']));

    expect($inbox->received)->toHaveCount(1)
        ->and(MailDelivery::query()->count())->toBe(0);
});
