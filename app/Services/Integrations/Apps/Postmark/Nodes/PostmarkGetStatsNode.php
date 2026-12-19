<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

#[AsNode(type: 'postmark_get_stats', category: 'postmark')]
class PostmarkGetStatsNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Get Email Stats';
    }

    public function description(): string
    {
        return 'Reads the totals sent, bounced, spam complaints, opens and clicks for a date range, optionally for one tag.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'from_date' => Field::text('From', 'A date, e.g. 2026-03-01. Empty is the last 7 days.', '2026-03-01'),
                'to_date' => Field::advanced(Field::text('To', 'A date. Empty is today.', '2026-03-31')),
                'tag' => Field::advanced(Field::text('Tag')),
                'stream' => $this->streamField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $from = filled($config['from_date'] ?? null) ? Date::parse(Cast::string($config['from_date'])) : now()->subDays(7);
        $to = filled($config['to_date'] ?? null) ? Date::parse(Cast::string($config['to_date'])) : now();

        if ($to->lt($from)) {
            throw new InvalidArgumentException('"To" is before "From".');
        }

        $stats = (array) $this->postmark($context, $config, 'GET', '/stats/outbound', query: ['fromdate' => $from->toDateString(), 'todate' => $to->toDateString(), 'tag' => filled($config['tag'] ?? null) ? trim(Cast::string($config['tag'])) : null, 'messagestream' => filled($config['stream'] ?? null) ? trim(Cast::string($config['stream'])) : null]);

        return [
            'sent' => $stats['Sent'] ?? 0,
            'bounced' => $stats['Bounced'] ?? 0,
            'bounce_rate' => $stats['BounceRate'] ?? 0,
            'spam_complaints' => $stats['SpamComplaints'] ?? 0,
            'opens' => $stats['Opens'] ?? 0,
            'unique_opens' => $stats['UniqueOpens'] ?? 0,
            'clicks' => $stats['TotalClicks'] ?? 0,
            'unique_clicks' => $stats['UniqueLinksClicked'] ?? 0,
            'tracked' => $stats['TotalTrackedLinksSent'] ?? 0,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }
}
