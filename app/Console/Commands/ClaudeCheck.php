<?php

namespace App\Console\Commands;

use App\Domain\AI\Services\AiGate;
use App\Domain\AI\Services\ClaudeClient;
use Illuminate\Console\Command;

/** Sends one tiny request through the configured Claude transport so a broken login shows up here, not in a queue job. */
class ClaudeCheck extends Command
{
    protected $signature = 'prospectai:claude-check';

    protected $description = 'Test the Claude connection (CLI login or API key) with a ~700-token request';

    public function handle(ClaudeClient $claude, AiGate $gate): int
    {
        $this->line("Transport: {$claude->transport()}  Model: {$claude->model()}");
        if ($claude->transport() === 'cli') {
            $this->line("Profile: {$claude->profile()}  Config dir: ".($claude->configDir() ?? '~/.claude (default)'));
        }

        if (! $claude->available()) {
            $this->error($claude->transport() === 'cli'
                ? 'claude CLI not found. Install it, run `claude` once to log in, or set PROSPECTAI_CLAUDE_CLI_BIN.'
                : 'PROSPECTAI_CLAUDE_API_KEY is empty.');

            return self::FAILURE;
        }

        try {
            $before = $gate->usedTokens();
            $json = $claude->json('Return JSON only: {"ok": true}', 'ping', 50);
            $this->info('OK: '.json_encode($json).'  tokens used: '.($gate->usedTokens() - $before));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
