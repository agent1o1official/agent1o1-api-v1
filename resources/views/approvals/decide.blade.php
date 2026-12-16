<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $approval->title }}</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f6f6f7; color: #1f2328; margin: 0; padding: 24px 16px; }
        .card { max-width: 560px; margin: 0 auto; background: #fff; border: 1px solid #e3e4e8; border-radius: 12px; padding: 24px; }
        h1 { font-size: 18px; margin: 0 0 8px; }
        .muted { color: #656d76; font-size: 14px; }
        pre { background: #f6f8fa; border-radius: 8px; padding: 12px; overflow-x: auto; font-size: 13px; white-space: pre-wrap; word-break: break-word; }
        textarea { width: 100%; box-sizing: border-box; border: 1px solid #d0d7de; border-radius: 8px; padding: 8px; font: inherit; min-height: 72px; }
        .buttons { display: flex; gap: 8px; margin-top: 12px; }
        button { flex: 1; border: 0; border-radius: 8px; padding: 12px; font-size: 15px; font-weight: 600; cursor: pointer; }
        .approve { background: #1f883d; color: #fff; }
        .reject { background: #eef0f2; color: #cf222e; }
        .notice { font-weight: 600; }
    </style>
</head>
<body>
<div class="card">
    <h1>{{ $approval->title }}</h1>
    @if (filled($approval->summary))
        <p class="muted">{{ $approval->summary }}</p>
    @endif
    @if (filled($approval->destination))
        <p class="muted">To: {{ $approval->destination }}</p>
    @endif
    @if (filled($approval->content_preview))
        <pre>{{ $approval->content_preview }}</pre>
    @endif
    @if (filled($approval->recommendation_reason))
        <p class="muted">Recommendation: {{ $approval->recommendation_reason }}</p>
    @endif

    @if ($notice !== null)
        <p class="notice">{{ $notice }}</p>
    @endif

    @if ($formUrl !== null)
        <form method="POST" action="{{ $formUrl }}">
            <label class="muted" for="note">Note (optional)</label>
            <textarea id="note" name="note" maxlength="1000"></textarea>
            <div class="buttons">
                <button class="approve" type="submit" name="decision" value="approve">Approve</button>
                <button class="reject" type="submit" name="decision" value="reject">Reject</button>
            </div>
        </form>
    @else
        <p class="muted">This is {{ str_replace('_', ' ', $approval->status->value) }}.</p>
    @endif
</div>
</body>
</html>
