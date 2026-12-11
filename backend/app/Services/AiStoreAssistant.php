<?php

namespace App\Services;

use App\Support\AssistantPrompt;

/**
 * Vero local assistant (clothing store).
 *
 * Its behaviour is NOT written here: every phrase and answer lives in resources/ai-prompts/vero-assistant.txt
 * (config vero.assistant_prompt) and is read through App\Support\AssistantPrompt. This class only matches the
 * customer's message against that file and picks the answer in the customer's language.
 * No external model, API key, network call or third-party AI service is used.
 */
class AiStoreAssistant
{
    /** Used only when the instruction file is missing or broken: the assistant must never invent answers. */
    private const FALLBACK = [
        'ar' => 'المساعد غير متاح حالياً. يمكنك تصفح المتجر أو التواصل مع فريق Vero.',
        'en' => 'The assistant is unavailable right now. You can browse the store or contact the Vero team.',
    ];

    /**
     * @return array{reply: string, link: ?string, local: bool, prompt_loaded: bool, matched: bool, intent: ?string, product_aware: bool}
     */
    public function reply(string $message): array
    {
        $prompt = AssistantPrompt::current();
        $message = trim($message);
        $arabic = self::isArabic($message);

        if (! $prompt['loaded']) {
            return $this->result($this->say($arabic, self::FALLBACK['ar'], self::FALLBACK['en']), null, false, false, null, false);
        }

        if ($message === '') {
            return $this->result($this->fixed($prompt, 'empty', $arabic), null, true, false, null, false);
        }

        $text = $this->normalize($message);

        foreach ($prompt['intents'] as $intent) {
            if (! $this->matches($text, $intent['phrases'])) {
                continue;
            }

            $answer = $this->say($arabic, $intent['ar'], $intent['en']) . $this->extra($intent['extra'], $arabic);
            if ($intent['id'] === 'greeting' && $arabic && str_contains($text, 'سلام')) {
                $answer = 'وعليكم السلام! ' . $answer;
            }
            $link = $intent['link'] !== null ? ($prompt['links'][$intent['link']] ?? null) : null;

            return $this->result($answer, $link, true, true, $intent['id'], (bool) $intent['product_aware']);
        }

        // Anything the file does not recognise gets the fixed out-of-scope reply, in the customer's language.
        return $this->result($this->fixed($prompt, 'out_of_scope', $arabic), null, true, false, null, false);
    }

    /** Arabic if the message contains any Arabic-script letter; otherwise English. */
    public static function isArabic(string $message): bool
    {
        return (bool) preg_match('/[\x{0600}-\x{06FF}]/u', $message);
    }

    /** A fixed reply ([reply:<name>]) from the instruction file. */
    public function fixedReply(string $name, bool $arabic): string
    {
        $prompt = AssistantPrompt::current();

        return $prompt['loaded'] ? $this->fixed($prompt, $name, $arabic) : $this->say($arabic, self::FALLBACK['ar'], self::FALLBACK['en']);
    }

    /** Fills a [product] template from the file. Values come from the database; placeholders are replaced in one pass. */
    public function productTemplate(string $key, bool $arabic, array $values = []): string
    {
        $template = AssistantPrompt::current()['product'][$key . '_' . ($arabic ? 'ar' : 'en')] ?? '';
        $map = [];
        foreach ($values as $name => $value) {
            $map['{' . $name . '}'] = (string) $value;
        }

        return strtr($template, $map);
    }

    public function stopWords(): array
    {
        return AssistantPrompt::current()['stopwords'];
    }

    public function isLoaded(): bool
    {
        return AssistantPrompt::current()['loaded'];
    }

    /** Contact details, delivery areas and opening hours come from config (VERO_* env values); nothing is invented when unset. */
    private function extra(?string $kind, bool $arabic): string
    {
        return match ($kind) {
            'contact' => $this->contactDetails($arabic),
            'delivery' => $this->configLine($arabic, config('vero.delivery.areas'), 'مناطق التوصيل', 'Delivery areas'),
            'hours' => $this->configLine($arabic, config('vero.opening_hours'), 'مواعيد العمل', 'Opening hours'),
            default => '',
        };
    }

    private function contactDetails(bool $arabic): string
    {
        $c = config('vero.contact', []);
        $parts = [];
        foreach ([['phone', 'الهاتف', 'Phone'], ['whatsapp', 'واتساب', 'WhatsApp'], ['email', 'البريد', 'Email'], ['address', 'العنوان', 'Address']] as [$key, $ar, $en]) {
            if (! empty($c[$key])) {
                $parts[] = ($arabic ? $ar : $en) . ': ' . $c[$key];
            }
        }

        return $parts === [] ? '' : ' ' . implode(' | ', $parts);
    }

    private function configLine(bool $arabic, ?string $value, string $ar, string $en): string
    {
        return filled($value) ? ' ' . ($arabic ? $ar : $en) . ': ' . $value : '';
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower($value, 'UTF-8');
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}ـ]/u', '', $value) ?? $value;
        $value = strtr($value, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
        // Curly apostrophes (phones) behave like the plain one.
        $value = str_replace(['’', '‘'], "'", $value);

        return preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
    }

    private function matches(string $text, array $phrases): bool
    {
        foreach ($phrases as $phrase) {
            $phrase = $this->normalize($phrase);
            if ($phrase === '') {
                continue;
            }
            // Latin phrases must match whole words ("men" must not match "women"); Arabic phrases match as substrings.
            $found = preg_match('/^[a-z0-9 \']+$/i', $phrase)
                ? preg_match('/(?<![a-z0-9])' . preg_quote($phrase, '/') . '(?![a-z0-9])/i', $text)
                : mb_strpos($text, $phrase) !== false;
            if ($found) {
                return true;
            }
        }

        return false;
    }

    private function fixed(array $prompt, string $name, bool $arabic): string
    {
        $reply = $prompt['replies'][$name] ?? [];

        return $this->say($arabic, $reply['ar'] ?? self::FALLBACK['ar'], $reply['en'] ?? self::FALLBACK['en']);
    }

    private function say(bool $arabic, string $ar, string $en): string
    {
        return $arabic ? $ar : $en;
    }

    private function result(string $reply, ?string $link, bool $loaded, bool $matched, ?string $intent, bool $productAware): array
    {
        return ['reply' => $reply, 'link' => $link, 'local' => true, 'prompt_loaded' => $loaded, 'matched' => $matched, 'intent' => $intent, 'product_aware' => $productAware];
    }
}
