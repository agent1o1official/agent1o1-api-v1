<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Exceptions\ApiException;
use App\Models\Orb\Task;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Handoffs\Handoffs;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Answer the customer an agent handed over, on their channel; it reaches someone outside, so it waits for the owner's decision. */
final readonly class ReplyToCustomerTool implements ActsWithEffect, Tool
{
    public const string NAME = 'reply_to_customer';

    public function __construct(private Task $task) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Sends a reply to the customer this task is about, on the channel they wrote from, in the owner\'s name.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        try {
            resolve(Handoffs::class)->reply($this->task, $request->string('text')->toString());
        } catch (ApiException $e) {
            return "Couldn't send it: {$e->getMessage()}";
        }

        return 'Sent to the customer.';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['text' => $schema->string()->required()];
    }

    /**
     * Writing to a customer reaches outside.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::External;
    }

    /**
     * Show who gets what.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        $handoffs = resolve(Handoffs::class);
        $conversation = $handoffs->conversationFor($this->task);
        $customer = $conversation === null ? 'the customer' : $handoffs->customerName($conversation);

        return new ActionPreview(
            title: "Reply to {$customer}",
            destination: $conversation?->channelConversation?->account->kind->label(),
            recipients: [$customer],
            contentPreview: Cast::string($arguments['text'] ?? ''),
        );
    }
}
