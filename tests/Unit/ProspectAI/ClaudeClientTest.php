<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\AI\Services\AiGate;
use App\Domain\AI\Services\AiSettings;
use App\Domain\AI\Services\ClaudeClient;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ClaudeClientTest extends TestCase
{
    private function client(?AiGate $gate = null): ClaudeClient
    {
        $settings = Mockery::mock(AiSettings::class);
        $settings->shouldReceive('all')->andReturn((new AiSettings)->defaults());
        $gate ??= tap(Mockery::mock(AiGate::class), function ($g) {
            $g->shouldReceive('assertAllowed');
            $g->shouldReceive('record');
            $g->shouldReceive('isAiUrl')->andReturn(false);   // global HTTP middleware resolves the gate from the container
        });
        $this->app->instance(AiGate::class, $gate);

        return new ClaudeClient($gate, $settings);
    }

    public function test_cli_call_is_headless_without_tools_and_meters_usage(): void
    {
        config(['prospectai.claude.transport' => 'cli', 'prospectai.claude.cli' => [
            // Any real executable works: the client resolves and checks the path before spawning.
            'binary' => PHP_BINARY, 'model' => 'haiku', 'effort' => 'low', 'timeout' => 30, 'home' => '/home/u',
            'profile' => 'claude-personal', 'profiles' => ['claude' => null, 'claude-personal' => '.claude-personal'],
        ]]);
        Process::fake(['*' => Process::result(json_encode([
            'subtype' => 'success', 'is_error' => false, 'result' => "```json\n{\"summary\":\"ok\"}\n```",
            'usage' => ['input_tokens' => 2, 'cache_creation_input_tokens' => 600, 'cache_read_input_tokens' => 100, 'output_tokens' => 40],
        ]))]);

        $gate = Mockery::mock(AiGate::class);
        $gate->shouldReceive('assertAllowed')->once();
        $gate->shouldReceive('record')->once()->with(702, 40, 'cli:claude-personal');

        $this->assertSame(['summary' => 'ok'], $this->client($gate)->json('sys', 'scraped <text>', 300));

        Process::assertRan(function (PendingProcess $p) {
            $cmd = $p->command;

            return $cmd[0] === PHP_BINARY && in_array('-p', $cmd, true)
                && $p->environment['HOME'] === '/home/u'                 // never left to inheritance (artisan serve drops it)
                && str_starts_with($p->environment['PATH'], dirname(PHP_BINARY))
                && $cmd[array_search('--tools', $cmd, true) + 1] === ''
                && in_array('--strict-mcp-config', $cmd, true) && in_array('--safe-mode', $cmd, true)
                && $cmd[array_search('--model', $cmd, true) + 1] === 'haiku'
                && $p->input === 'scraped <text>'                       // prompt goes through stdin, never argv
                && $p->environment['ANTHROPIC_API_KEY'] === false        // subscription login, not an inherited key
                && $p->environment['CLAUDE_CODE_MAX_OUTPUT_TOKENS'] === '300'
                && $p->environment['CLAUDE_CONFIG_DIR'] === '/home/u/.claude-personal';
        });
    }

    public function test_web_search_enables_only_that_tool_and_more_turns(): void
    {
        config(['prospectai.claude.transport' => 'cli', 'prospectai.claude.cli.binary' => PHP_BINARY]);
        Process::fake(['*' => Process::result(json_encode(['subtype' => 'success', 'is_error' => false, 'result' => '{"businesses":[]}', 'usage' => []]))]);

        $this->client()->json('sys', 'user', 500, webSearch: true, maxTurns: 6, timeout: 200);

        Process::assertRan(function (PendingProcess $p) {
            $cmd = $p->command;

            return $cmd[array_search('--tools', $cmd, true) + 1] === 'WebSearch'
                && $cmd[array_search('--allowedTools', $cmd, true) + 1] === 'WebSearch'
                && $cmd[array_search('--max-turns', $cmd, true) + 1] === '6'
                && $p->timeout === 200;
        });
    }

    public function test_missing_binary_is_reported_as_unavailable(): void
    {
        config(['prospectai.claude.transport' => 'cli', 'prospectai.claude.cli.binary' => '/nonexistent/claude']);
        $this->assertFalse($this->client()->available());

        config(['prospectai.claude.cli.binary' => PHP_BINARY]);
        $this->assertTrue($this->client()->available());
    }

    public function test_default_profile_clears_inherited_config_dir_and_unknown_profile_fails(): void
    {
        config(['prospectai.claude.cli.profile' => 'claude', 'prospectai.claude.cli.config_dir' => null]);
        $this->assertNull($this->client()->configDir());

        config(['prospectai.claude.cli.config_dir' => '/srv/claude-login']);
        $this->assertSame('/srv/claude-login', $this->client()->configDir());

        config(['prospectai.claude.cli.config_dir' => null, 'prospectai.claude.cli.profile' => 'nope']);
        $this->expectException(RuntimeException::class);
        $this->client()->configDir();
    }

    public function test_cli_error_result_is_raised(): void
    {
        config(['prospectai.claude.transport' => 'cli']);
        Process::fake(['*' => Process::result(json_encode(['subtype' => 'success', 'is_error' => true, 'result' => 'Not logged in']))]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not logged in');
        $this->client()->json('sys', 'user');
    }

    public function test_api_transport_uses_key_and_never_spawns_cli(): void
    {
        config(['prospectai.claude.transport' => 'api', 'prospectai.claude.key' => 'test-key', 'prospectai.claude.model' => 'claude-sonnet-5-5']);
        Process::fake();
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => '{"a":1}']]])]);

        $this->assertSame(['a' => 1], $this->client()->json('sys', 'user', 200));
        Process::assertNothingRan();
        Http::assertSent(fn ($r) => $r['max_tokens'] === 200 && $r->hasHeader('x-api-key', 'test-key'));
    }

    public function test_json_is_recovered_from_fences_and_prose(): void
    {
        $this->assertSame(['x' => 1], ClaudeClient::decodeJson('{"x":1}'));
        $this->assertSame(['x' => 1], ClaudeClient::decodeJson("```json\n{\"x\":1}\n```"));
        $this->assertSame(['x' => 1], ClaudeClient::decodeJson('Here you go: {"x":1} hope it helps'));
        $this->assertNull(ClaudeClient::decodeJson('no json here'));
    }
}
