<?php

declare(strict_types=1);

namespace App\Services\Integrations\Secrets;

use App\Contracts\Integrations\HandledByEngine;
use App\Contracts\Integrations\Node;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\DataTransform\PureDataNode;
use App\Services\Integrations\Nodes\DataTransform\RunCodeNode;
use App\Services\Integrations\Nodes\DataTransform\TransformNode;
use App\Services\Integrations\Nodes\FlowLogic\DelayNode;
use App\Services\Integrations\Nodes\FlowLogic\FilterNode;
use App\Services\Integrations\Nodes\FlowLogic\RouterNode;
use App\Services\Integrations\Nodes\FlowLogic\SwitchNode;
use App\Services\Integrations\Nodes\InputsOutputs\WorkflowOutputNode;
use App\Services\Integrations\Templates\SafePattern;
use App\Services\Integrations\Templates\TemplatePaths;

/**
 * Find the settings that would let run data decide where a step's secret goes.
 *
 * In a step that uses a secret, only content may be filled from the run.
 * Every other field must be written out, or come from a secret or variable.
 * The list of content fields is an allow-list, so a destination field nobody
 * thought of stays closed.
 */
final readonly class SecretDestinations
{
    /** Fields that only say what is sent. */
    public const array CONTENT_FIELDS = ['body', 'body_html', 'html', 'text', 'message', 'content', 'subject', 'title', 'description', 'summary', 'caption', 'comment', 'note', 'notes'];

    /** What a workflow may also fill from the run: record data, files and how the request is made. */
    private const array RECORD_FIELDS = ['fields', 'properties', 'custom_fields', 'metadata', 'values', 'rows', 'file', 'file_base64', 'filename', 'mime_type', 'method', 'timeout_seconds'];

    /** Template roots the run's data can't change. */
    private const array FIXED_ROOTS = ['secrets', 'vars', 'run'];

    /** Headers that can send a request somewhere other than its URL says. */
    private const array ROUTING_HEADERS = ['host', 'forwarded', 'x-forwarded-host', 'x-forwarded-server', 'x-host', 'x-original-url', 'x-rewrite-url'];

    /** Headers SafeHttp keeps when a redirect leaves the site. */
    private const array FORWARDED_HEADERS = ['accept', 'accept-language', 'content-type', 'user-agent'];

    /** Nodes that only work on data inside the run. */
    private const array LOCAL_NODES = [HandledByEngine::class, PureDataNode::class, RunCodeNode::class, TransformNode::class, DelayNode::class, FilterNode::class, RouterNode::class, SwitchNode::class, WorkflowOutputNode::class];

    /**
     * Get the settings, before templating, that must not be filled from the run.
     *
     * @param  array<string, mixed>  $config
     *
     * @return list<string>
     */
    public function exposed(Node $node, array $config, ResolvedSecrets $secrets): array
    {
        $properties = Cast::array($node->configSchema()['properties'] ?? []);

        if ($secrets->sensitiveKeys === [] || $this->staysInside($node, $properties)) {
            return [];
        }

        $exposed = [];
        $openPath = false;

        foreach ($config as $field => $value) {
            if (str_starts_with($field, '_')) {
                continue;
            }

            if ($field === 'url' || str_ends_with($field, '_url') || (Cast::array($properties[$field] ?? [])['format'] ?? null) === 'uri') {
                if (! $this->fromRun($value)) {
                    continue;
                }

                if (is_string($value) && $this->hasFixedHost($value, $secrets)) {
                    $openPath = true;
                } else {
                    $exposed[] = $field;
                }
            } elseif ($this->mixes($value, $secrets) || ($this->fromRun($value) && ! $this->mayBeFromRun($field, $value))) {
                $exposed[] = $field;
            }
        }

        // A path the run chooses can hit a redirect on the fixed host, which carries the body and a few headers elsewhere.
        if ($openPath) {
            foreach ($config as $field => $value) {
                $carried = match (true) {
                    $field === 'headers' => is_array($value) && array_any(array_keys($value), fn (int|string $name): bool => in_array(strtolower((string) $name), self::FORWARDED_HEADERS, true) && $this->usesSensitive($value[$name], $secrets)),
                    $field === 'url' || str_ends_with($field, '_url') => false,
                    default => $this->usesSensitive($value, $secrets),
                };

                if ($carried) {
                    $exposed[] = $field;
                }
            }
        }

        return array_values(array_unique($exposed));
    }

    /**
     * Say why a step was refused.
     *
     * @param  list<string>  $fields
     */
    public static function refusal(array $fields): string
    {
        return "A step that uses a secret can't let run data choose where it goes. Use a fixed value or a variable for: ".implode(', ', $fields).'.';
    }

    /**
     * Determine whether a node makes no requests of its own; one that can download a file by link does.
     *
     * @param  array<array-key, mixed>  $properties
     */
    private function staysInside(Node $node, array $properties): bool
    {
        return ! isset($properties['file_url']) && array_any(self::LOCAL_NODES, fn (string $class): bool => $node instanceof $class);
    }

    /** Determine whether a setting the run fills can only change what is sent. */
    private function mayBeFromRun(string $field, mixed $value): bool
    {
        if ($field === 'headers') {
            return is_array($value) && ! array_any(array_keys($value), fn (int|string $name): bool => in_array(strtolower(trim((string) $name)), self::ROUTING_HEADERS, true) && $this->fromRun($value[$name]));
        }

        return in_array($field, self::CONTENT_FIELDS, true) || in_array($field, self::RECORD_FIELDS, true);
    }

    /** Determine whether any expression in a value is filled from the run. */
    private function fromRun(mixed $value): bool
    {
        return array_any(TemplatePaths::referencedIn($value), fn (string $path): bool => ! in_array(explode('.', $path)[0], self::FIXED_ROOTS, true));
    }

    /** Determine whether a value references a secret. */
    private function usesSensitive(mixed $value, ResolvedSecrets $secrets): bool
    {
        return array_any(TemplatePaths::referencedIn($value), function (string $path) use ($secrets): bool {
            $segments = explode('.', $path);

            return in_array($segments[0], ['secrets', 'vars'], true) && in_array($segments[1] ?? '', $secrets->sensitiveKeys, true);
        });
    }

    /** Determine whether one piece of text holds both a secret and run data, which could be a link around the secret. */
    private function mixes(mixed $value, ResolvedSecrets $secrets): bool
    {
        if (is_array($value)) {
            return array_any($value, fn (mixed $item): bool => $this->mixes($item, $secrets));
        }

        return $this->usesSensitive($value, $secrets) && $this->fromRun($value);
    }

    /** Determine whether a URL's scheme and host are settled before the first thing the run fills in. */
    private function hasFixedHost(string $url, ResolvedSecrets $secrets): bool
    {
        $filled = preg_replace_callback(SafePattern::EMBEDDED, function (array $matches) use ($secrets): string {
            $segments = explode('.', TemplatePaths::normalize($matches[1]));
            $value = in_array($segments[0], ['secrets', 'vars'], true) && count($segments) === 2 ? ($secrets->values[$segments[1]] ?? null) : null;

            return $value ?? $matches[0];
        }, $url) ?? $url;

        return preg_match('~^\s*https?://[^/?#\\\\\s{}]+[/?#]~i', explode('{{', $filled)[0]) === 1;
    }
}
