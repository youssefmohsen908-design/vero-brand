<?php

namespace App\Console\Commands;

use App\Support\AssistantPrompt;
use Illuminate\Console\Command;

class AssistantCheck extends Command
{
    protected $signature = 'vero:assistant-check';

    protected $description = 'Validate resources/ai-prompts/vero-assistant.txt (the assistant\'s instruction file)';

    public function handle(): int
    {
        $path = (string) config('vero.assistant_prompt');
        if (! is_file($path)) {
            $this->error("Instruction file not found: {$path}");

            return self::FAILURE;
        }

        $data = AssistantPrompt::parse((string) file_get_contents($path));
        $problems = AssistantPrompt::problems($data);
        if (! $data['loaded']) {
            $problems[] = 'The file needs [reply:out_of_scope] (ar + en) and at least one [intent:*] section.';
        }

        if ($problems !== []) {
            foreach ($problems as $problem) {
                $this->error($problem);
            }

            return self::FAILURE;
        }

        $this->info(sprintf('OK: %d intents, %d links, %d stop words. Local only: no API, no key.', count($data['intents']), count($data['links']), count($data['stopwords'])));

        return self::SUCCESS;
    }
}
