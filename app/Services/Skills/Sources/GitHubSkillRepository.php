<?php

declare(strict_types=1);

namespace App\Services\Skills\Sources;

use App\Exceptions\Skills\SkillPublishBlocked;
use App\Models\Skills\SkillSource;
use App\Services\Integrations\Credentials\CredentialTokens;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Skills\Packages\SkillPackageWriter;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PharData;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * Read and write a skill repository on GitHub: branches, the files at a commit, write access, forks, merges and commits.
 *
 * A source without an account reads public repositories. Errors on a two-way
 * source say the local edits are kept.
 */
final readonly class GitHubSkillRepository
{
    private const string BASE_URL = 'https://api.github.com';

    public const int MAX_ARCHIVE_BYTES = 25 * 1024 * 1024;

    public const int MAX_UNPACKED_BYTES = 50 * 1024 * 1024;

    public function __construct(
        private CredentialTokens $tokens,
    ) {}

    /** Determine whether anyone can read a repository; null when GitHub can't say right now. */
    public function isPublic(string $repo): ?bool
    {
        try {
            $response = $this->anonymous()->get(self::BASE_URL."/repos/{$repo}");
        } catch (ConnectionException) {
            return null;
        }

        if ($response->status() === 404) {
            return false;
        }

        return $response->successful() ? $response->json('private') === false : null;
    }

    /** Get the source's branch, or the repository's default. */
    public function branch(SkillSource $source): string
    {
        return filled($source->branch) ? (string) $source->branch : Cast::string($this->get($source, "/repos/{$source->repo}")->json('default_branch'));
    }

    /** Get the latest commit on a branch. */
    public function headCommit(SkillSource $source, string $branch): string
    {
        $sha = $this->get($source, "/repos/{$source->repo}/branches/".rawurlencode($branch))->json('commit.sha');

        return is_string($sha) && $sha !== '' ? $sha : throw new RuntimeException("GitHub returned no commit for branch \"{$branch}\".");
    }

    /**
     * Get the repository's text files at a commit, by path; links and files over 256 KB are left out.
     *
     * @return array<string, string>
     */
    public function files(SkillSource $source, string $sha): array
    {
        $archive = sys_get_temp_dir().'/skills-'.Str::random(32).'.tar.gz';
        $tar = Str::beforeLast($archive, '.gz');

        try {
            $this->download($source, $sha, $archive);
            $this->unpack($archive, $tar);

            return $this->read($tar, $source->two_way);
        } finally {
            File::delete(array_filter([$archive, $tar], is_file(...)));
        }
    }

    /**
     * Get what the source's account may do with the repository, and why it can't publish when it can't.
     *
     * @return array{repo: string, branch: string, private: bool, can_push: bool, reason: ?string, parent_repo: ?string}
     */
    public function access(SkillSource $source): array
    {
        $metadata = Cast::array($this->get($source, "/repos/{$source->repo}")->json());
        $branch = filled($source->branch) ? (string) $source->branch : Cast::string($metadata['default_branch'] ?? '');
        $protected = (bool) $this->get($source, "/repos/{$source->repo}/branches/".rawurlencode($branch))->json('protected');

        $reason = match (true) {
            $source->credential === null => 'Connect GitHub to publish changes.',
            data_get($metadata, 'permissions.push') !== true => 'This account can read this repository but cannot publish to it. Choose your repository or fork this one.',
            (bool) ($metadata['archived'] ?? false), (bool) ($metadata['disabled'] ?? false) => 'This repository is archived or disabled. Choose another repository.',
            $protected => 'This branch is protected. Choose an unprotected branch for automatic publishing.',
            default => null,
        };

        $parent = data_get($metadata, 'parent.full_name');

        return ['repo' => $source->repo, 'branch' => $branch, 'private' => (bool) ($metadata['private'] ?? false), 'can_push' => $reason === null, 'reason' => $reason, 'parent_repo' => is_string($parent) ? $parent : null];
    }

    /**
     * Refuse unless the source's account can publish to its branch.
     *
     * @return array{repo: string, branch: string, private: bool, can_push: bool, reason: ?string, parent_repo: ?string}
     *
     * @throws SkillPublishBlocked
     */
    public function requireWriteAccess(SkillSource $source): array
    {
        if ($source->credential === null) {
            throw new SkillPublishBlocked('Connect GitHub to publish changes. Your local edits are saved.');
        }

        $access = $this->access($source);

        return $access['can_push'] ? $access : throw new SkillPublishBlocked((string) $access['reason']);
    }

    /** Fork the repository into the account's own, and get the fork's name. */
    public function createFork(SkillSource $source): string
    {
        if ($source->credential === null) {
            throw new SkillPublishBlocked('Connect GitHub before creating a fork.');
        }

        $login = $this->get($source, '/user')->json('login');

        if (! is_string($login) || preg_match('/^[A-Za-z0-9-]+$/', $login) !== 1) {
            throw new RuntimeException('GitHub returned no account name.');
        }

        if (strcasecmp(Str::before($source->repo, '/'), $login) === 0) {
            throw new RuntimeException('This repository already belongs to your account. Use its sync settings to enable publishing.');
        }

        $fork = $this->write($source, 'POST', 'forks', ['default_branch_only' => false])->json('full_name');

        return is_string($fork) && strcasecmp($fork, $login.'/'.Str::after($source->repo, '/')) === 0 ? $fork : throw new RuntimeException('GitHub did not return the requested fork.');
    }

    /** Determine whether a new fork's branch exists yet; GitHub creates forks in the background. */
    public function forkReady(SkillSource $source): bool
    {
        $response = $this->request($source)->get(self::BASE_URL."/repos/{$source->repo}/branches/".rawurlencode((string) $source->branch));

        if (in_array($response->status(), [404, 409], true)) {
            return false;
        }

        $response->throw(fn (Response $response): never => throw $this->failure($source, $response));

        return filled($response->json('commit.sha'));
    }

    /**
     * Compare two commits.
     *
     * @return array<string, mixed>
     */
    public function compare(SkillSource $source, string $base, string $head): array
    {
        return array_filter(Cast::array($this->get($source, "/repos/{$source->repo}/compare/".rawurlencode($base).'...'.rawurlencode($head))->json()), is_string(...), ARRAY_FILTER_USE_KEY);
    }

    /** Merge a commit into the source's branch. */
    public function merge(SkillSource $source, string $head): void
    {
        try {
            $this->write($source, 'POST', 'merges', ['base' => $source->branch, 'head' => $head, 'commit_message' => 'Merge reviewed upstream skill updates']);
        } catch (RuntimeException $e) {
            throw str_contains(strtolower($e->getMessage()), 'merge conflict') ? new RuntimeException('Original updates conflict with your fork. Resolve the merge on GitHub, then sync again.', previous: $e) : $e;
        }
    }

    /**
     * Commit file changes on a branch, and get the new commit; a null content deletes the file.
     *
     * @param  array<string, ?string>  $changes
     */
    public function commit(SkillSource $source, string $branch, string $parent, array $changes): string
    {
        $this->requireWriteAccess($source);
        $base = $this->get($source, "/repos/{$source->repo}/git/commits/{$parent}")->json('tree.sha');

        if (! is_string($base) || $base === '') {
            throw new RuntimeException('GitHub returned no base tree.');
        }

        $tree = [];

        foreach ($changes as $path => $content) {
            $tree[] = ['path' => $path, 'mode' => '100644', 'type' => 'blob', ...($content === null ? ['sha' => null] : ['content' => $content])];
        }

        $treeSha = $this->write($source, 'POST', 'git/trees', ['base_tree' => $base, 'tree' => $tree])->json('sha');

        if (! is_string($treeSha) || $treeSha === '') {
            throw new RuntimeException('GitHub returned no tree for the skill changes.');
        }

        $sha = $this->write($source, 'POST', 'git/commits', ['message' => 'Sync workspace skills', 'tree' => $treeSha, 'parents' => [$parent]])->json('sha');

        if (! is_string($sha) || $sha === '') {
            throw new RuntimeException('GitHub returned no commit for the skill changes.');
        }

        $this->write($source, 'PATCH', 'git/refs/heads/'.str_replace('%2F', '/', rawurlencode($branch)), ['sha' => $sha, 'force' => false]);

        return $sha;
    }

    /** Stream the archive at a commit to disk, stopping once it is too large. */
    private function download(SkillSource $source, string $sha, string $archive): void
    {
        $body = $this->request($source)->timeout(120)->withOptions(['stream' => true])->get(self::BASE_URL."/repos/{$source->repo}/tarball/{$sha}")
            ->throw(fn (Response $response): never => throw $this->failure($source, $response))
            ->toPsrResponse()
            ->getBody();

        $this->writeWithin($archive, self::MAX_ARCHIVE_BYTES, 'The repository', fn (): ?string => $body->eof() ? null : $body->read(65536));
    }

    /** Decompress the archive to disk, so a highly compressible one is refused before it is read. */
    private function unpack(string $archive, string $tar): void
    {
        $compressed = gzopen($archive, 'rb');

        if ($compressed === false) {
            throw new RuntimeException('GitHub returned an archive that could not be read.');
        }

        try {
            $this->writeWithin($tar, self::MAX_UNPACKED_BYTES, 'The unpacked repository', function () use ($compressed): ?string {
                if (gzeof($compressed)) {
                    return null;
                }

                $chunk = gzread($compressed, 65536);

                return $chunk === false ? throw new RuntimeException('GitHub returned an archive that could not be read.') : $chunk;
            });
        } finally {
            gzclose($compressed);
        }
    }

    /**
     * Write chunks to a file until there are no more, refusing to go past the limit.
     *
     * @param  Closure(): ?string  $next
     */
    private function writeWithin(string $path, int $limit, string $subject, Closure $next): void
    {
        $file = fopen($path, 'wb');

        if ($file === false) {
            throw new RuntimeException('The repository could not be saved for reading. Try again.');
        }

        try {
            for ($size = 0; ($chunk = $next()) !== null;) {
                $size += strlen($chunk);

                if ($size > $limit) {
                    throw new RuntimeException($subject.' is larger than '.intdiv($limit, 1024 * 1024).' MB. Keep skills in a smaller repository.');
                }

                fwrite($file, $chunk);
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * Read a downloaded archive's files.
     *
     * @return array<string, string>
     */
    private function read(string $archive, bool $strict): array
    {
        try {
            $tar = new PharData($archive);
        } catch (Throwable $e) {
            throw new RuntimeException('GitHub returned an archive that could not be read.', previous: $e);
        }

        $prefix = 'phar://'.$tar->getPath().'/';
        $files = [];
        $entries = new RecursiveIteratorIterator($tar, RecursiveIteratorIterator::LEAVES_ONLY);
        $entries->setMaxDepth(32);

        foreach ($entries as $entry) {
            if (! $entry instanceof SplFileInfo || $entry->isLink()) {
                continue;
            }

            if ($strict && $entry->isFile() && $entry->getSize() > SkillPackageWriter::MAX_FILE_BYTES) {
                throw new RuntimeException('Two-way sync cannot safely read a repository containing files larger than 256 KB.');
            }

            if (! $entry->isFile() || $entry->getSize() > SkillPackageWriter::MAX_FILE_BYTES || $entry->getSize() === 0) {
                continue;
            }

            $path = Str::after(Str::after($entry->getPathname(), $prefix), '/');
            $contents = $path === '' ? false : file_get_contents($entry->getPathname());

            if ($contents === false) {
                throw new RuntimeException("GitHub returned an unreadable repository file: {$path}.");
            }

            $files[$path] = $contents;
        }

        unset($entries, $tar);

        return $files;
    }

    /**
     * Send a change to the repository.
     *
     * @param  array<string, mixed>  $data
     */
    private function write(SkillSource $source, string $method, string $endpoint, array $data): Response
    {
        return $this->request($source)
            ->send($method, self::BASE_URL."/repos/{$source->repo}/{$endpoint}", ['json' => $data])
            ->throw(function (Response $response) use ($source): never {
                if (in_array($response->status(), [401, 403, 404, 422], true) && $response->header('X-RateLimit-Remaining') !== '0') {
                    throw new SkillPublishBlocked('Cannot publish to GitHub: '.Str::limit(Cast::string($response->json('message') ?? 'Reconnect GitHub or choose a writable repository and branch.'), 300));
                }

                throw $this->failure($source, $response);
            });
    }

    /** Read from GitHub. */
    private function get(SkillSource $source, string $endpoint): Response
    {
        return $this->request($source)->get(self::BASE_URL.$endpoint)->throw(fn (Response $response): never => throw $this->failure($source, $response));
    }

    /** Start a request, with the source's account when it has one. */
    private function request(SkillSource $source): PendingRequest
    {
        $request = $this->anonymous();

        return $source->credential === null ? $request : $request->withToken($this->tokens->accessToken($source->credential));
    }

    /** Start a request without an account. */
    private function anonymous(): PendingRequest
    {
        return Http::withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'])->connectTimeout(10)->timeout(30);
    }

    /** Turn a GitHub error into a message the member can act on. */
    private function failure(SkillSource $source, Response $response): RuntimeException
    {
        $message = match (true) {
            $response->status() === 404 => $source->credential === null
                ? "Couldn't find {$source->repo} or its branch. A private repository needs a connected GitHub account."
                : "Couldn't find {$source->repo} or its branch, or the connected GitHub account can't see it.",
            $response->status() === 401 => 'GitHub rejected the connected account. Reconnect GitHub in Apps.',
            $response->status() === 403 && $response->header('X-RateLimit-Remaining') === '0' => "GitHub's rate limit was reached. It will sync again later".($source->credential === null ? '; connect a GitHub account for a higher limit.' : '.'),
            default => 'GitHub error: '.Str::limit(Cast::string($response->json('message') ?? $response->body()), 200),
        };

        if ($source->two_way && (in_array($response->status(), [401, 404], true) || ($response->status() === 403 && $response->header('X-RateLimit-Remaining') !== '0'))) {
            return new SkillPublishBlocked($message.' Your local edits are saved.');
        }

        return new RuntimeException($message);
    }
}
