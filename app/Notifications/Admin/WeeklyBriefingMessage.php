<?php

declare(strict_types=1);

namespace App\Notifications\Admin;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The weekly briefing, emailed to the super admin alert recipients. */
final class WeeklyBriefingMessage extends Notification
{
    /**
     * @param  array<string, mixed>  $briefing
     */
    public function __construct(public readonly array $briefing) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Get the mail representation of the notification. */
    public function toMail(object $notifiable): MailMessage
    {
        $money = fn (mixed $cents): string => '$'.number_format((is_numeric($cents) ? (float) $cents : 0.0) / 100, 2);
        /** @var array{new_mrr?: int, churned_mrr?: int, net_new_mrr?: int} $revenue */
        $revenue = is_array($this->briefing['revenue'] ?? null) ? $this->briefing['revenue'] : [];
        /** @var array{revenue_cents?: int, ai_cost_cents?: int, margin_cents?: int} $economics */
        $economics = is_array($this->briefing['economics'] ?? null) ? $this->briefing['economics'] : [];

        return new MailMessage()
            ->subject('[Super Admin] Weekly briefing')
            ->line('Week: '.(is_string($this->briefing['week'] ?? null) ? $this->briefing['week'] : ''))
            ->line('New revenue: '.$money($revenue['new_mrr'] ?? 0).' a month, lost: '.$money($revenue['churned_mrr'] ?? 0).', net: '.$money($revenue['net_new_mrr'] ?? 0).'.')
            ->line('Last 7 days: revenue '.$money($economics['revenue_cents'] ?? 0).', AI cost '.$money($economics['ai_cost_cents'] ?? 0).', margin '.$money($economics['margin_cents'] ?? 0).'.')
            ->line('AI spend forecast for next week: '.$money($this->briefing['spend_next_week'] ?? 0).'.')
            ->line('Customers losing money: '.count(is_array($this->briefing['losing_money'] ?? null) ? $this->briefing['losing_money'] : []).', likely to churn: '.count(is_array($this->briefing['likely_to_churn'] ?? null) ? $this->briefing['likely_to_churn'] : []).', ready to upgrade: '.count(is_array($this->briefing['ready_to_upgrade'] ?? null) ? $this->briefing['ready_to_upgrade'] : []).'.')
            ->line('Open recommendations: '.(is_int($this->briefing['open_recommendations'] ?? null) ? $this->briefing['open_recommendations'] : 0).'.');
    }
}
