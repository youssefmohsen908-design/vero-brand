<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Loads and parses resources/ai-prompts/vero-assistant.txt (config vero.assistant_prompt): the single source of the
 * assistant's behaviour. Local file only: no network, no API, no key. The parsed result is cached per file version
 * (path + modification time + size), so editing the file takes effect immediately.
 *
 * Sections:  [meta]  [links]  [reply:<name>]  [product]  [stopwords]  [intent:<id>]
 * Values:    "key: value" (one line). Intent phrases are separated by " | ".
 */
class AssistantPrompt
{
    /** @var array<string, array{path: string, data: array}> */
    private static array $memo = [];

    /** @return array{loaded: bool, links: array<string,string>, replies: array<string,array<string,string>>, product: array<string,string>, stopwords: string[], intents: array<int,array<string,mixed>>} */
    public static function current(): array
    {
        $path = (string) config('vero.assistant_prompt');

        try {
            if (! is_file($path) || ! is_readable($path)) {
                return self::empty();
            }

            $version = md5($path . '|' . filemtime($path) . '|' . filesize($path));
            if (isset(self::$memo[$path]) && self::$memo[$path]['version'] === $version) {
                return self::$memo[$path]['data'];
            }

            $data = Cache::remember('assistant.prompt.' . $version, 3600, fn () => self::parse((string) file_get_contents($path)));
            self::$memo[$path] = ['version' => $version, 'data' => $data];

            return $data;
        } catch (Throwable $e) {
            report($e);

            return self::empty();
        }
    }

    public static function parse(string $text): array
    {
        $data = ['loaded' => false, 'links' => [], 'replies' => [], 'product' => [], 'stopwords' => [], 'intents' => []];
        $kind = null;   // links | reply | product | stopwords | intent | meta
        $name = null;
        $intent = null;

        $flush = function () use (&$intent, &$data) {
            if ($intent !== null && ($intent['phrases'] ?? []) !== []) {
                $data['intents'][] = $intent;
            }
            $intent = null;
        };

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (preg_match('/^\[([a-z_]+)(?::([a-z0-9_]+))?\]$/i', $line, $m)) {
                $flush();
                $kind = strtolower($m[1]);
                $name = $m[2] ?? null;
                if ($kind === 'intent' && $name !== null) {
                    $intent = ['id' => $name, 'phrases' => [], 'ar' => '', 'en' => '', 'link' => null, 'extra' => null, 'product_aware' => false];
                }

                continue;
            }

            if (! preg_match('/^([a-z_]+):\s*(.*)$/iu', $line, $m)) {
                continue;
            }
            [$key, $value] = [strtolower($m[1]), trim($m[2])];

            match ($kind) {
                'links' => $data['links'][$key] = $value,
                'reply' => $data['replies'][(string) $name][$key] = $value,
                'product' => $data['product'][$key] = $value,
                'stopwords' => $key === 'words' ? $data['stopwords'] = self::list($value) : null,
                'intent' => self::intentValue($intent, $key, $value),
                default => null,
            };
        }
        $flush();

        $data['loaded'] = isset($data['replies']['out_of_scope']['ar'], $data['replies']['out_of_scope']['en']) && $data['intents'] !== [];

        return $data;
    }

    /** Problems found in a parsed file (used by `php artisan vero:assistant-check` and the tests). @return string[] */
    public static function problems(array $data): array
    {
        $problems = [];
        foreach (['out_of_scope', 'empty', 'product_not_found'] as $reply) {
            foreach (['ar', 'en'] as $lang) {
                if (blank($data['replies'][$reply][$lang] ?? null)) {
                    $problems[] = "[reply:{$reply}] is missing `{$lang}:`";
                }
            }
        }
        foreach (['single', 'description', 'options', 'out_of_stock', 'many', 'item'] as $key) {
            foreach (['ar', 'en'] as $lang) {
                if (blank($data['product']["{$key}_{$lang}"] ?? null)) {
                    $problems[] = "[product] is missing `{$key}_{$lang}:`";
                }
            }
        }
        $ids = [];
        foreach ($data['intents'] as $intent) {
            $id = $intent['id'];
            if (isset($ids[$id])) {
                $problems[] = "[intent:{$id}] is defined twice";
            }
            $ids[$id] = true;
            foreach (['ar', 'en'] as $lang) {
                if (blank($intent[$lang])) {
                    $problems[] = "[intent:{$id}] is missing `{$lang}:`";
                }
            }
            if ($intent['link'] !== null && ! isset($data['links'][$intent['link']])) {
                $problems[] = "[intent:{$id}] uses unknown link `{$intent['link']}`";
            }
            if ($intent['extra'] !== null && ! in_array($intent['extra'], ['contact', 'delivery', 'hours'], true)) {
                $problems[] = "[intent:{$id}] uses unknown extra `{$intent['extra']}`";
            }
        }
        foreach ($data['links'] as $name => $url) {
            if (! str_starts_with($url, '/')) {
                $problems[] = "[links] `{$name}` must be a local path starting with /";
            }
        }

        return $problems;
    }

    private static function intentValue(?array &$intent, string $key, string $value): void
    {
        if ($intent === null) {
            return;
        }
        match ($key) {
            'phrases' => $intent['phrases'] = self::list($value),
            'ar', 'en' => $intent[$key] = $value,
            'link', 'extra' => $intent[$key] = $value !== '' ? $value : null,
            'product_aware' => $intent['product_aware'] = in_array(strtolower($value), ['yes', 'true', '1'], true),
            default => null,
        };
    }

    /** @return string[] */
    private static function list(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode('|', $value)), fn ($v) => $v !== ''));
    }

    private static function empty(): array
    {
        return ['loaded' => false, 'links' => [], 'replies' => [], 'product' => [], 'stopwords' => [], 'intents' => []];
    }
}
