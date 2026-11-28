<?php

namespace App\Domain\AI\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * One entry point for every Claude call, with two transports:
 *
 *  - cli (default): runs the locally logged-in `claude` CLI headless (`claude -p`) under the chosen login profile
 *    (claude | claude-personal), billed to the Claude subscription,
 *    no API key needed. Tools, MCP, skills, CLAUDE.md and the Claude Code system prompt are all switched off, so a call
 *    costs roughly the same tokens as a bare API request, and scraped website text cannot make it run anything.
 *  - api: Anthropic Messages API with PROSPECTAI_CLAUDE_API_KEY.
 *
 * Both paths go through AiGate: blocked when AI is off or a token cap is hit, and real usage is recorded.
 * (API calls are metered by the HTTP middleware; CLI calls are metered here because they are not HTTP.)
 */
class ClaudeClient
{
    /** @var array{input:int,output:int} token usage of the most recent call, for per-workspace governance logs */
    private array $lastUsage = ['input' => 0, 'output' => 0];

    public function __construct(private AiGate $gate, private AiSettings $settings) {}

    /** @return array{input:int,output:int} */
    public function lastUsage(): array
    {
        return $this->lastUsage;
    }

    public function transport(): string
    {
        return config('prospectai.claude.transport') === 'api' ? 'api' : 'cli';
    }

    public function model(): string
    {
        return $this->transport() === 'cli'
            ? (string) config('prospectai.claude.cli.model', 'sonnet')
            : (string) config('prospectai.claude.model');
    }

    public function profile(): string
    {
        return (string) config('prospectai.claude.cli.profile', 'claude-personal');
    }

    /** CLAUDE_CONFIG_DIR for the chosen profile; null = the CLI default (~/.claude). */
    public function configDir(): ?string
    {
        $cfg = config('prospectai.claude.cli');
        if (filled($cfg['config_dir'] ?? null)) {
            return $cfg['config_dir'];
        }
        $profiles = $cfg['profiles'] ?? [];
        if (! array_key_exists($this->profile(), $profiles)) {
            throw new RuntimeException("Unknown Claude CLI profile \"{$this->profile()}\". Use one of: ".implode(', ', array_keys($profiles)));
        }
        $dir = $profiles[$this->profile()];
        if ($dir === null || str_starts_with($dir, '/')) {
            return $dir;
        }

        return rtrim($this->home(), '/').'/'.$dir;
    }

    /** Home directory of the CLI login (PROSPECTAI_CLAUDE_CLI_HOME, else the PHP user's home). */
    public function home(): string
    {
        $home = config('prospectai.claude.cli.home') ?: getenv('HOME');
        if (! $home && function_exists('posix_getpwuid')) {
            $home = posix_getpwuid(posix_geteuid())['dir'] ?? '';
        }

        return rtrim((string) $home, '/');
    }

    /**
     * Absolute path of the CLI binary, or null when it cannot be found.
     * Resolved here instead of relying on the child's PATH: under `php artisan serve` Symfony Process only forwards
     * variables that also appear in $_SERVER, so PATH (and HOME) never reach the child process.
     */
    public function binary(): ?string
    {
        static $resolved = [];
        $bin = (string) config('prospectai.claude.cli.binary', 'claude');
        if (str_contains($bin, '/')) {
            return is_file($bin) && is_executable($bin) ? $bin : null;
        }
        $home = $this->home();
        $dirs = array_merge(
            explode(PATH_SEPARATOR, (string) getenv('PATH')),
            [$home.'/.local/bin', $home.'/.claude/local', $home.'/.npm-global/bin', '/usr/local/bin', '/usr/bin', '/opt/homebrew/bin'],
        );
        $key = $bin.'|'.$home;
        if (! array_key_exists($key, $resolved)) {
            $resolved[$key] = null;
            foreach (array_unique(array_filter($dirs)) as $dir) {
                $path = rtrim($dir, '/').'/'.$bin;
                if (is_file($path) && is_executable($path)) {
                    $resolved[$key] = $path;
                    break;
                }
            }
        }

        return $resolved[$key];
    }

    /** Configured enough to try: an API key for api, a resolvable binary for cli. */
    public function available(): bool
    {
        return $this->transport() === 'api' ? filled(config('prospectai.claude.key')) : $this->binary() !== null;
    }

    /**
     * Sends one system + user message and returns the decoded JSON object from the reply.
     * $maxOutputTokens defaults to the runtime "max_output_tokens" setting.
     */
    public function json(string $system, string $user, ?int $maxOutputTokens = null, bool $webSearch = false, int $maxTurns = 1, ?int $timeout = null): array
    {
        $max = $maxOutputTokens ?? (int) $this->settings->all()['max_output_tokens'];
        $text = $this->transport() === 'api'
            ? $this->viaApi($system, $user, $max, $webSearch, $maxTurns, $timeout)
            : $this->viaCli($system, $user, $max, $webSearch, $maxTurns, $timeout);

        $json = self::decodeJson($text);
        if ($json === null) {
            throw new RuntimeException('Claude did not return valid JSON.');
        }

        return $json;
    }

    private function viaApi(string $system, string $user, int $max, bool $webSearch = false, int $maxTurns = 1, ?int $timeout = null): string
    {
        $key = config('prospectai.claude.key');
        if (! $key) {
            throw new RuntimeException('PROSPECTAI_CLAUDE_API_KEY is not configured (or set PROSPECTAI_CLAUDE_TRANSPORT=cli).');
        }
        $model = (string) config('prospectai.claude.model');
        $body = [
            'model' => $model,
            'max_tokens' => $max,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $user]],
        ];
        if ($webSearch) {
            // Server-side tool: Anthropic runs the searches, no client loop. Models older than 4.6 only have the basic variant.
            $old = (bool) preg_match('/claude-(?:[a-z]+-)?(?:[0-3]|4-[0-5])(?:\D|$)/', $model);
            $body['tools'] = [['type' => $old ? 'web_search_20250305' : 'web_search_20260209', 'name' => 'web_search', 'max_uses' => max(1, $maxTurns)]];
        }

        $response = Http::timeout($timeout ?? 90)->withHeaders([
            'x-api-key' => $key,
            'anthropic-version' => config('prospectai.claude.version', '2023-06-01'),
            'content-type' => 'application/json',
        ])->post(config('prospectai.claude.endpoint'), $body)->throw()->json();
        $this->lastUsage = AiGate::extractUsage($response);

        // With web search the answer is spread over several text blocks between the search results.
        return collect($response['content'] ?? [])->where('type', 'text')->pluck('text')->implode('');
    }

    private function viaCli(string $system, string $user, int $max, bool $webSearch = false, int $maxTurns = 1, ?int $timeout = null): string
    {
        $this->gate->assertAllowed();
        $cfg = config('prospectai.claude.cli');
        $binary = $this->binary();
        if ($binary === null) {
            throw new RuntimeException('Claude CLI tidak ditemukan. Isi PROSPECTAI_CLAUDE_CLI_BIN dengan path lengkap, mis. '.$this->home().'/.local/bin/claude');
        }

        $command = [
            $binary, '-p',
            '--output-format', 'json',
            '--model', $this->model(),
            '--system-prompt', $system,
            // No tools at all, or only WebSearch (runs on Anthropic's side; nothing can touch this machine).
            '--tools', $webSearch ? 'WebSearch' : '',
            ...($webSearch ? ['--allowedTools', 'WebSearch'] : []),
            '--strict-mcp-config',
            '--safe-mode',
            '--disable-slash-commands',
            '--no-session-persistence',
            '--max-turns', (string) max(1, $maxTurns),
        ];
        if (filled($cfg['effort'] ?? null)) {
            array_push($command, '--effort', $cfg['effort']);
        }

        $env = [
            // An inherited key would silently switch the CLI from the subscription to API billing.
            'ANTHROPIC_API_KEY' => false,
            'CLAUDE_CODE_MAX_OUTPUT_TOKENS' => (string) $max,
            'CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC' => '1',
            'DISABLE_AUTOUPDATER' => '1',
            // Passed explicitly: neither is guaranteed to be inherited (see binary()).
            'HOME' => $this->home(),
            'PATH' => dirname($binary).PATH_SEPARATOR.(getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
        ];
        // Always set or clear it explicitly, so a value inherited from the shell never picks the wrong login.
        $env['CLAUDE_CONFIG_DIR'] = $this->configDir() ?? false;

        // Neutral working directory: no project CLAUDE.md or settings get picked up.
        $workdir = storage_path('app/claude-cli');
        File::ensureDirectoryExists($workdir);

        $result = Process::path($workdir)->env($env)->timeout($timeout ?? (int) ($cfg['timeout'] ?? 120))
            ->input($user)->run($command);

        $out = json_decode($result->output(), true);
        if (! is_array($out)) {
            $err = trim(mb_substr($result->errorOutput() ?: $result->output(), 0, 300));
            throw new RuntimeException('Claude CLI failed'.($err !== '' ? ": {$err}" : " (exit {$result->exitCode()})."));
        }

        $this->lastUsage = $usage = self::cliUsage($out);
        $this->gate->record($usage['input'], $usage['output'], 'cli:'.$this->profile());

        if (($out['is_error'] ?? false) || ($out['subtype'] ?? 'success') !== 'success') {
            throw new RuntimeException('Claude CLI error: '.mb_substr((string) ($out['result'] ?? $out['subtype'] ?? 'unknown'), 0, 300));
        }

        return (string) ($out['result'] ?? '');
    }

    /** Pure: token counts from `claude -p --output-format json`, cache reads/writes counted as input. @return array{input:int,output:int} */
    public static function cliUsage(array $out): array
    {
        $u = is_array($out['usage'] ?? null) ? $out['usage'] : [];

        return [
            'input' => (int) ($u['input_tokens'] ?? 0) + (int) ($u['cache_creation_input_tokens'] ?? 0) + (int) ($u['cache_read_input_tokens'] ?? 0),
            'output' => (int) ($u['output_tokens'] ?? 0),
        ];
    }

    /** Pure: accepts a bare JSON object, one wrapped in ``` fences, or one surrounded by stray prose. */
    public static function decodeJson(string $text): ?array
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(.*?)```/s', $text, $m)) {
            $text = trim($m[1]);
        }
        $json = json_decode($text, true);
        if (! is_array($json)) {
            $start = strpos($text, '{');
            $end = strrpos($text, '}');
            $json = ($start !== false && $end > $start) ? json_decode(substr($text, $start, $end - $start + 1), true) : null;
        }

        return is_array($json) ? $json : null;
    }
}
