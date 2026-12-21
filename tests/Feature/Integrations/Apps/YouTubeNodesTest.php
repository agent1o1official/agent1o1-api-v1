<?php

declare(strict_types=1);

use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Http\SafeHttp;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeAddVideoToPlaylistNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeCreatePlaylistNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeDeleteCommentNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeDeletePlaylistNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeDeleteVideoNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeGetCaptionsNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeGetChannelNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeGetVideoNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeListCommentsNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeListPlaylistsNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeListPlaylistVideosNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeListSubscribersNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeListSubscriptionsNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubePostCommentNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeRateVideoNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeRemoveVideoFromPlaylistNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeReplyToCommentNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeSearchVideosNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeSubscribeToChannelNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeUnsubscribeFromChannelNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeUpdatePlaylistNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeUpdateVideoNode;
use App\Services\Integrations\Apps\YouTube\Nodes\YouTubeUploadVideoNode;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    syncSetup('connectors');
    $this->workspace = Workspace::factory()->create();
    ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id,
        'connector_id' => Connector::query()->where('key', 'google_youtube')->sole()->id,
        'name' => 'Main',
        'data' => ['access_token' => 'ya29-test'],
    ]);
});

/**
 * Run a YouTube node with the workspace's connected account.
 *
 * @param  class-string<Node>  $class
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function runYouTubeNode(string $class, array $config = []): array
{
    return resolve($class)->execute(new NodeContext(test()->workspace->id), $config);
}

it('registers every youtube node under the google_youtube category', function (): void {
    foreach ([
        'search_videos', 'get_video', 'get_channel', 'list_playlist_videos', 'list_comments',
        'list_playlists', 'create_playlist', 'update_playlist', 'delete_playlist', 'add_video_to_playlist', 'remove_video_from_playlist',
        'update_video', 'rate_video', 'delete_video', 'post_comment', 'reply_to_comment', 'delete_comment',
        'list_subscriptions', 'subscribe_to_channel', 'unsubscribe_from_channel', 'list_subscribers', 'upload_video', 'get_captions',
    ] as $suffix) {
        expect(AsNode::of(resolve(NodeRegistry::class)->resolve("google_youtube_{$suffix}")::class)?->category)->toBe('google_youtube');
    }
});

it('searches videos and flattens each result', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [[
        'id' => ['kind' => 'youtube#video', 'videoId' => 'abc123XYZ_-'],
        'snippet' => ['title' => 'Intro', 'channelId' => 'UC1', 'channelTitle' => 'Ch', 'publishedAt' => '2026-01-01T00:00:00Z', 'thumbnails' => ['high' => ['url' => 'https://i.ytimg.com/x.jpg']]],
    ]]])]);

    $output = runYouTubeNode(YouTubeSearchVideosNode::class, ['query' => 'laravel', 'order' => 'date', 'channel_id' => 'UC1']);

    expect($output['videos'][0])->toBe([
        'video_id' => 'abc123XYZ_-',
        'title' => 'Intro',
        'channel_id' => 'UC1',
        'channel_title' => 'Ch',
        'published_at' => '2026-01-01T00:00:00Z',
        'thumbnail' => 'https://i.ytimg.com/x.jpg',
        'url' => 'https://www.youtube.com/watch?v=abc123XYZ_-',
    ]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/youtube/v3/search')
        && str_contains($request->url(), 'type=video') && str_contains($request->url(), 'order=date') && str_contains($request->url(), 'channelId=UC1'));
});

it('reads a video by link with its counts', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [[
        'id' => 'dQw4w9WgXcQ',
        'snippet' => ['title' => 'Song', 'channelId' => 'UC1'],
        'contentDetails' => ['duration' => 'PT3M33S'],
        'statistics' => ['viewCount' => '100', 'likeCount' => '10', 'commentCount' => '2'],
    ]]])]);

    $output = runYouTubeNode(YouTubeGetVideoNode::class, ['video_id' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=5s']);

    expect($output)->toMatchArray(['video_id' => 'dQw4w9WgXcQ', 'duration' => 'PT3M33S', 'views' => 100, 'likes' => 10, 'comments' => 2]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'id=dQw4w9WgXcQ'));
});

it('reads a video from a short link', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [['id' => 'dQw4w9WgXcQ', 'snippet' => []]]])]);

    runYouTubeNode(YouTubeGetVideoNode::class, ['video_id' => 'https://youtu.be/dQw4w9WgXcQ?si=x']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'id=dQw4w9WgXcQ'));
});

it('fails clearly when a video does not exist', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => []])]);

    runYouTubeNode(YouTubeGetVideoNode::class, ['video_id' => 'nope']);
})->throws(RuntimeException::class, 'no video found');

it('reads the connected account\'s own channel when none is given', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [[
        'id' => 'UC1', 'snippet' => ['title' => 'Me', 'customUrl' => '@me'],
        'statistics' => ['subscriberCount' => '1200', 'videoCount' => '30', 'viewCount' => '99999'],
        'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UU1']],
    ]]])]);

    $output = runYouTubeNode(YouTubeGetChannelNode::class);

    expect($output)->toMatchArray(['channel_id' => 'UC1', 'handle' => '@me', 'subscribers' => 1200, 'videos' => 30, 'views' => 99999, 'uploads_playlist_id' => 'UU1', 'url' => 'https://www.youtube.com/channel/UC1']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'mine=true') && ! str_contains($request->url(), 'forHandle'));
});

it('looks a channel up by handle or by id', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [['id' => 'UC2', 'snippet' => []]]])]);

    runYouTubeNode(YouTubeGetChannelNode::class, ['channel' => '@laravel']);
    runYouTubeNode(YouTubeGetChannelNode::class, ['channel' => 'UC2']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'forHandle=%40laravel') && ! str_contains($request->url(), 'mine='));
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'id=UC2'));
});

it('fails clearly when a channel does not exist', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response([])]);

    runYouTubeNode(YouTubeGetChannelNode::class, ['channel' => 'UCnone']);
})->throws(RuntimeException::class, 'no channel found');

it('lists a playlist\'s videos', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [[
        'snippet' => ['title' => 'Ep 1', 'resourceId' => ['videoId' => 'v1'], 'videoOwnerChannelId' => 'UC1', 'channelTitle' => 'Ch'],
        'contentDetails' => ['videoId' => 'v1', 'videoPublishedAt' => '2026-02-02T00:00:00Z'],
    ]]])]);

    $output = runYouTubeNode(YouTubeListPlaylistVideosNode::class, ['playlist_id' => 'PL1']);

    expect($output['videos'][0])->toMatchArray(['video_id' => 'v1', 'title' => 'Ep 1', 'published_at' => '2026-02-02T00:00:00Z', 'channel_id' => 'UC1']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/playlistItems') && str_contains($request->url(), 'playlistId=PL1'));
});

it('turns a channel id into its uploads playlist', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => []])]);

    runYouTubeNode(YouTubeListPlaylistVideosNode::class, ['channel_id' => 'UCabc123']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'playlistId=UUabc123'));
});

it('needs a playlist or a channel', function (): void {
    Http::fake();

    runYouTubeNode(YouTubeListPlaylistVideosNode::class);
})->throws(InvalidArgumentException::class, 'choose a playlist or enter a channel ID');

it('triggers on new videos, newest first, keyed by video id', function (): void {
    $node = resolve(YouTubeListPlaylistVideosNode::class);

    expect($node->triggerItems(['videos' => [['video_id' => 'v1']]], []))->toHaveCount(1)
        ->and($node->triggerItemId(['video_id' => 'v1']))->toBe('v1')
        ->and($node->triggerListsNewestFirst())->toBeTrue()
        ->and($node->triggerName())->toBe('YouTube: New video');
});

it('lists the newest comments and triggers on them', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [[
        'id' => 'c1',
        'snippet' => ['totalReplyCount' => 2, 'topLevelComment' => ['snippet' => [
            'authorDisplayName' => 'Ada', 'authorChannelId' => ['value' => 'UCada'], 'textDisplay' => 'Great', 'likeCount' => 3, 'publishedAt' => '2026-01-01T00:00:00Z', 'videoId' => 'v1',
        ]]],
    ]]])]);

    $node = resolve(YouTubeListCommentsNode::class);
    $output = runYouTubeNode(YouTubeListCommentsNode::class, ['video_id' => 'v1']);

    expect($output['comments'][0])->toBe([
        'comment_id' => 'c1', 'author' => 'Ada', 'author_channel_id' => 'UCada', 'text' => 'Great', 'likes' => 3, 'reply_count' => 2, 'published_at' => '2026-01-01T00:00:00Z', 'video_id' => 'v1',
    ]);
    expect($node->triggerItemId($output['comments'][0]))->toBe('c1');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/commentThreads') && str_contains($request->url(), 'order=time'));
});

it('shows the youtube error message', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['error' => ['message' => 'quotaExceeded']], 403)]);

    runYouTubeNode(YouTubeSearchVideosNode::class, ['query' => 'x']);
})->throws(RuntimeException::class, 'YouTube API error [/search]: quotaExceeded');

it('marks reads, writes and deletions so an agent asks before the risky ones', function (): void {
    $effects = [
        YouTubeListPlaylistsNode::class => ActionEffect::Read,
        YouTubeListSubscriptionsNode::class => ActionEffect::Read,
        YouTubeListSubscribersNode::class => ActionEffect::Read,
        YouTubeCreatePlaylistNode::class => ActionEffect::Write,
        YouTubePostCommentNode::class => ActionEffect::Write,
        YouTubeRateVideoNode::class => ActionEffect::Write,
        YouTubeDeleteVideoNode::class => ActionEffect::Destructive,
        YouTubeDeletePlaylistNode::class => ActionEffect::Destructive,
        YouTubeDeleteCommentNode::class => ActionEffect::Destructive,
        YouTubeRemoveVideoFromPlaylistNode::class => ActionEffect::Destructive,
        YouTubeUnsubscribeFromChannelNode::class => ActionEffect::Destructive,
    ];

    foreach ($effects as $class => $effect) {
        expect(resolve($class)->effect([]))->toBe($effect);
    }
});

it('lists the account\'s own playlists, or a channel\'s', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [[
        'id' => 'PL1', 'snippet' => ['title' => 'Mix', 'channelId' => 'UC1'], 'status' => ['privacyStatus' => 'public'], 'contentDetails' => ['itemCount' => 4],
    ]]])]);

    $output = runYouTubeNode(YouTubeListPlaylistsNode::class);
    runYouTubeNode(YouTubeListPlaylistsNode::class, ['channel_id' => 'UC9']);

    expect($output['playlists'][0])->toMatchArray(['playlist_id' => 'PL1', 'title' => 'Mix', 'privacy' => 'public', 'video_count' => 4, 'url' => 'https://www.youtube.com/playlist?list=PL1']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/playlists') && str_contains($request->url(), 'mine=true'));
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'channelId=UC9') && ! str_contains($request->url(), 'mine='));
});

it('creates a private playlist by default', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['id' => 'PL2', 'snippet' => ['title' => 'New']])]);

    $output = runYouTubeNode(YouTubeCreatePlaylistNode::class, ['title' => 'New']);

    expect($output)->toMatchArray(['playlist_id' => 'PL2', 'title' => 'New']);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains($request->url(), '/playlists?part=snippet,status')
        && $request['snippet']['title'] === 'New' && $request['status']['privacyStatus'] === 'private');
});

it('keeps a playlist\'s other fields when updating one', function (): void {
    Http::fake([
        'www.googleapis.com/youtube/v3/playlists?part=snippet%2Cstatus&id=PL1' => Http::response(['items' => [['id' => 'PL1', 'snippet' => ['title' => 'Old', 'description' => 'Keep me'], 'status' => ['privacyStatus' => 'unlisted']]]]),
        'www.googleapis.com/youtube/*' => Http::response(['id' => 'PL1', 'snippet' => ['title' => 'Renamed']]),
    ]);

    runYouTubeNode(YouTubeUpdatePlaylistNode::class, ['playlist_id' => 'PL1', 'title' => 'Renamed']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
        && $request['id'] === 'PL1' && $request['snippet'] === ['title' => 'Renamed', 'description' => 'Keep me']
        && $request['status']['privacyStatus'] === 'unlisted');
});

it('fails clearly when the playlist to update does not exist', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => []])]);

    runYouTubeNode(YouTubeUpdatePlaylistNode::class, ['playlist_id' => 'PLnone']);
})->throws(RuntimeException::class, 'no playlist found');

it('deletes a playlist', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response('', 204)]);

    $output = runYouTubeNode(YouTubeDeletePlaylistNode::class, ['playlist_id' => 'PL1']);

    expect($output)->toBe(['deleted' => true, 'playlist_id' => 'PL1']);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), '/playlists?id=PL1'));
});

it('adds a video to a playlist from a link, at a position', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['id' => 'item1', 'snippet' => ['position' => 0]])]);

    $output = runYouTubeNode(YouTubeAddVideoToPlaylistNode::class, ['playlist_id' => 'PL1', 'video_id' => 'https://youtu.be/dQw4w9WgXcQ', 'position' => 0]);

    expect($output)->toBe(['playlist_item_id' => 'item1', 'playlist_id' => 'PL1', 'video_id' => 'dQw4w9WgXcQ', 'position' => 0]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request['snippet']['playlistId'] === 'PL1'
        && $request['snippet']['resourceId'] === ['kind' => 'youtube#video', 'videoId' => 'dQw4w9WgXcQ']
        && $request['snippet']['position'] === 0);
});

it('removes a video from a playlist by finding its playlist item', function (): void {
    Http::fake([
        'www.googleapis.com/youtube/v3/playlistItems?*' => Http::sequence()
            ->push(['items' => [['id' => 'itemA'], ['id' => 'itemB']]])
            ->push('', 204)
            ->push('', 204),
    ]);

    $output = runYouTubeNode(YouTubeRemoveVideoFromPlaylistNode::class, ['playlist_id' => 'PL1', 'video_id' => 'dQw4w9WgXcQ']);

    expect($output)->toBe(['removed' => 2, 'playlist_id' => 'PL1', 'video_id' => 'dQw4w9WgXcQ']);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), 'id=itemA'));
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), 'id=itemB'));
});

it('fails clearly when the video is not in the playlist', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => []])]);

    runYouTubeNode(YouTubeRemoveVideoFromPlaylistNode::class, ['playlist_id' => 'PL1', 'video_id' => 'dQw4w9WgXcQ']);
})->throws(RuntimeException::class, 'is not in that playlist');

it('sends a video\'s current settings back with the change, since an update resets what it omits', function (): void {
    Http::fake([
        'www.googleapis.com/youtube/v3/videos?part=snippet%2Cstatus&id=dQw4w9WgXcQ' => Http::response(['items' => [[
            'id' => 'dQw4w9WgXcQ',
            'snippet' => ['title' => 'Old', 'description' => 'Desc', 'categoryId' => '22', 'tags' => ['a'], 'channelId' => 'UC1', 'thumbnails' => []],
            'status' => ['privacyStatus' => 'private', 'embeddable' => true, 'uploadStatus' => 'processed'],
        ]]]),
        'www.googleapis.com/youtube/*' => Http::response(['id' => 'dQw4w9WgXcQ', 'snippet' => ['title' => 'New']]),
    ]);

    runYouTubeNode(YouTubeUpdateVideoNode::class, ['video_id' => 'dQw4w9WgXcQ', 'title' => 'New', 'privacy' => 'public']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
        && $request['snippet'] === ['title' => 'New', 'description' => 'Desc', 'categoryId' => '22', 'tags' => ['a']]
        && $request['status'] === ['privacyStatus' => 'public', 'embeddable' => true]);
});

it('fails clearly when the video to update does not exist', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => []])]);

    runYouTubeNode(YouTubeUpdateVideoNode::class, ['video_id' => 'nope']);
})->throws(RuntimeException::class, 'no video found');

it('rates and deletes a video', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response('', 204)]);

    $rated = runYouTubeNode(YouTubeRateVideoNode::class, ['video_id' => 'dQw4w9WgXcQ', 'rating' => 'like']);
    $deleted = runYouTubeNode(YouTubeDeleteVideoNode::class, ['video_id' => 'dQw4w9WgXcQ']);

    expect($rated)->toBe(['video_id' => 'dQw4w9WgXcQ', 'rating' => 'like'])
        ->and($deleted)->toBe(['deleted' => true, 'video_id' => 'dQw4w9WgXcQ']);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && str_contains($request->url(), '/videos/rate?id=dQw4w9WgXcQ&rating=like'));
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), '/videos?id=dQw4w9WgXcQ'));
});

it('posts a comment and replies to one', function (): void {
    Http::fake([
        'www.googleapis.com/youtube/v3/commentThreads*' => Http::response(['id' => 'c1', 'snippet' => ['topLevelComment' => ['snippet' => ['textDisplay' => 'Nice', 'publishedAt' => '2026-01-01T00:00:00Z']]]]),
        'www.googleapis.com/youtube/v3/comments*' => Http::response(['id' => 'r1', 'snippet' => ['textDisplay' => 'Thanks', 'publishedAt' => '2026-01-02T00:00:00Z']]),
    ]);

    $comment = runYouTubeNode(YouTubePostCommentNode::class, ['video_id' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'text' => 'Nice']);
    $reply = runYouTubeNode(YouTubeReplyToCommentNode::class, ['comment_id' => 'c1', 'text' => 'Thanks']);

    expect($comment)->toBe(['comment_id' => 'c1', 'video_id' => 'dQw4w9WgXcQ', 'text' => 'Nice', 'published_at' => '2026-01-01T00:00:00Z'])
        ->and($reply)->toBe(['reply_id' => 'r1', 'comment_id' => 'c1', 'text' => 'Thanks', 'published_at' => '2026-01-02T00:00:00Z']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/commentThreads')
        && $request['snippet']['videoId'] === 'dQw4w9WgXcQ' && $request['snippet']['topLevelComment']['snippet']['textOriginal'] === 'Nice');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/comments?part=snippet')
        && $request['snippet'] === ['parentId' => 'c1', 'textOriginal' => 'Thanks']);
});

it('deletes a comment', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response('', 204)]);

    $output = runYouTubeNode(YouTubeDeleteCommentNode::class, ['comment_id' => 'c1']);

    expect($output)->toBe(['deleted' => true, 'comment_id' => 'c1']);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), '/comments?id=c1'));
});

it('lists the channels the account subscribes to', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [[
        'id' => 'sub1', 'snippet' => ['title' => 'Laravel', 'publishedAt' => '2026-01-01T00:00:00Z', 'resourceId' => ['channelId' => 'UC7'], 'thumbnails' => ['default' => ['url' => 'https://i.ytimg.com/t.jpg']]],
    ]]])]);

    $output = runYouTubeNode(YouTubeListSubscriptionsNode::class);

    expect($output['subscriptions'][0])->toBe([
        'subscription_id' => 'sub1', 'channel_id' => 'UC7', 'title' => 'Laravel', 'thumbnail' => 'https://i.ytimg.com/t.jpg',
        'subscribed_at' => '2026-01-01T00:00:00Z', 'url' => 'https://www.youtube.com/channel/UC7',
    ]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'mine=true'));
});

it('subscribes to a channel by handle', function (): void {
    Http::fake([
        'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [['id' => 'UC7']]]),
        'www.googleapis.com/youtube/v3/subscriptions*' => Http::response(['id' => 'sub1', 'snippet' => ['title' => 'Laravel', 'resourceId' => ['channelId' => 'UC7']]]),
    ]);

    $output = runYouTubeNode(YouTubeSubscribeToChannelNode::class, ['channel' => '@laravel']);

    expect($output)->toMatchArray(['subscription_id' => 'sub1', 'channel_id' => 'UC7']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'forHandle=%40laravel'));
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['snippet']['resourceId'] === ['kind' => 'youtube#channel', 'channelId' => 'UC7']);
});

it('fails clearly when a handle matches no channel', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => []])]);

    runYouTubeNode(YouTubeSubscribeToChannelNode::class, ['channel' => '@nobody']);
})->throws(RuntimeException::class, 'no channel found with the handle');

it('unsubscribes by finding the subscription for the channel', function (): void {
    Http::fake([
        'www.googleapis.com/youtube/v3/subscriptions?part=id*' => Http::response(['items' => [['id' => 'sub1']]]),
        'www.googleapis.com/youtube/v3/subscriptions?id=sub1' => Http::response('', 204),
    ]);

    $output = runYouTubeNode(YouTubeUnsubscribeFromChannelNode::class, ['channel' => 'UC7']);

    expect($output)->toBe(['unsubscribed' => true, 'channel_id' => 'UC7']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'forChannelId=UC7'));
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), 'id=sub1'));
});

it('fails clearly when not subscribed to the channel', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => []])]);

    runYouTubeNode(YouTubeUnsubscribeFromChannelNode::class, ['channel' => 'UC7']);
})->throws(RuntimeException::class, 'not subscribed to the channel');

it('lists subscribers as the subscriber, and triggers on new ones keyed by channel id', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [[
        'id' => 'sub9', 'snippet' => ['publishedAt' => '2026-03-03T00:00:00Z', 'resourceId' => ['channelId' => 'UCme']],
        'subscriberSnippet' => ['channelId' => 'UCfan', 'title' => 'A Fan', 'thumbnails' => ['default' => ['url' => 'https://i.ytimg.com/f.jpg']]],
    ]]])]);

    $node = resolve(YouTubeListSubscribersNode::class);
    $output = runYouTubeNode(YouTubeListSubscribersNode::class);

    expect($output['subscribers'][0])->toMatchArray(['channel_id' => 'UCfan', 'title' => 'A Fan', 'subscribed_at' => '2026-03-03T00:00:00Z', 'url' => 'https://www.youtube.com/channel/UCfan'])
        ->and($node->triggerItems($output, []))->toHaveCount(1)
        ->and($node->triggerItemId($output['subscribers'][0]))->toBe('UCfan')
        ->and($node->triggerName())->toBe('YouTube: New subscriber');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'mySubscribers=true') && str_contains($request->url(), 'subscriberSnippet'));
});

it('uploads a video from a link through a resumable session', function (): void {
    Http::fake([
        'cdn.example.test/*' => Http::response('video-bytes', 200, ['Content-Type' => 'video/mp4']),
        'www.googleapis.com/upload/youtube/v3/videos?upload_id=abc' => Http::response(['id' => 'newVid12345', 'snippet' => ['title' => 'Recap']]),
        'www.googleapis.com/upload/youtube/v3/videos?*' => Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=abc']),
    ]);
    app()->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));

    $output = runYouTubeNode(YouTubeUploadVideoNode::class, [
        'video_url' => 'https://cdn.example.test/v.mp4', 'title' => 'Recap', 'tags' => ['a', ' '], 'made_for_kids' => false,
    ]);

    expect($output)->toMatchArray(['video_id' => 'newVid12345', 'title' => 'Recap']);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && str_contains($request->url(), 'uploadType=resumable')
        && $request->header('X-Upload-Content-Type') === ['video/mp4'] && $request->header('X-Upload-Content-Length') === ['11']
        && $request['snippet'] === ['title' => 'Recap', 'tags' => ['a']]
        && $request['status'] === ['privacyStatus' => 'private', 'selfDeclaredMadeForKids' => false]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request->body() === 'video-bytes');
});

it('refuses to upload from a private address', function (): void {
    Http::fake();

    runYouTubeNode(YouTubeUploadVideoNode::class, ['video_url' => 'http://169.254.169.254/latest', 'title' => 'x']);
})->throws(InvalidArgumentException::class, 'YouTube:');

it('fails clearly when the video file cannot be downloaded', function (): void {
    Http::fake(['cdn.example.test/*' => Http::response('', 404)]);
    app()->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));

    runYouTubeNode(YouTubeUploadVideoNode::class, ['video_url' => 'https://cdn.example.test/v.mp4', 'title' => 'x']);
})->throws(InvalidArgumentException::class, 'could not download');

it('reads the captions of an owned video in the chosen language', function (): void {
    Http::fake([
        'www.googleapis.com/youtube/v3/captions?*' => Http::response(['items' => [
            ['id' => 'cap-fr', 'snippet' => ['language' => 'fr']],
            ['id' => 'cap-en', 'snippet' => ['language' => 'en']],
        ]]),
        'www.googleapis.com/youtube/v3/captions/cap-en*' => Http::response("1\n00:00:00,000 --> 00:00:01,000\nHello\n"),
    ]);

    $output = runYouTubeNode(YouTubeGetCaptionsNode::class, ['video_id' => 'dQw4w9WgXcQ', 'language' => 'EN']);

    expect($output)->toMatchArray(['caption_id' => 'cap-en', 'language' => 'en', 'format' => 'srt'])
        ->and($output['captions'])->toContain('Hello');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/captions/cap-en') && str_contains($request->url(), 'tfmt=srt'));
});

it('fails clearly when a video has no captions in that language', function (): void {
    Http::fake(['www.googleapis.com/youtube/*' => Http::response(['items' => [['id' => 'c', 'snippet' => ['language' => 'fr']]]])]);

    runYouTubeNode(YouTubeGetCaptionsNode::class, ['video_id' => 'dQw4w9WgXcQ', 'language' => 'en']);
})->throws(RuntimeException::class, 'no captions found');
