<?php

namespace hexa_package_article_campaigns\Policies;

use Illuminate\Support\Str;

/**
 * Picks a focus phrase that is already natural in the exact draft.
 *
 * Automatic mode deliberately does not consume campaign search/discovery
 * queries: those phrases may describe the campaign broadly without being the
 * subject of a particular sourced article.
 */
final class CampaignSeoFocusKeywordResolver
{
    /** @var array<int, string> */
    private const STOP_WORDS = [
        'a', 'an', 'and', 'are', 'as', 'at', 'be', 'been', 'being', 'but', 'by',
        'for', 'from', 'has', 'have', 'how', 'in', 'into', 'is', 'it', 'its',
        'new', 'of', 'on', 'or', 'says', 'that', 'the', 'their', 'this', 'to',
        'was', 'were', 'what', 'when', 'where', 'which', 'who', 'why', 'will',
        'with', 'after', 'amid', 'over', 'report', 'reports', 'update', 'latest',
    ];

    /**
     * @param array<string, mixed> $article
     * @param array<string, mixed> $policy
     * @return array{keyword: string, strategy: string, source: string, confidence: int, reason: string}
     */
    public function resolve(array $article, array $policy = []): array
    {
        $strategy = strtolower(trim((string) ($policy['seo_keyword_strategy'] ?? $policy['strategy'] ?? 'automatic')));
        $fixed = $this->cleanPhrase((string) ($policy['seo_focus_keyword'] ?? $policy['focus_keyword'] ?? ''));

        if ($strategy === 'fixed') {
            return [
                'keyword' => $fixed,
                'strategy' => 'fixed',
                'source' => 'campaign_setting',
                'confidence' => $fixed === '' ? 0 : 100,
                'reason' => $fixed === ''
                    ? 'The campaign requires a fixed focus keyword, but none was configured.'
                    : 'The campaign explicitly configured this focus keyword.',
            ];
        }

        $title = trim((string) ($article['seo_title'] ?? $article['title'] ?? ''));
        $body = $this->plainText((string) ($article['html'] ?? $article['body'] ?? $article['content'] ?? ''));
        $opening = implode(' ', array_slice($this->tokens($body), 0, 100));
        $description = trim((string) ($article['meta_description'] ?? $article['description'] ?? $article['excerpt'] ?? ''));
        $existing = $this->cleanPhrase((string) ($article['focus_keyword'] ?? ''));

        if ($existing !== '' && $this->appears($existing, $title) && $this->appears($existing, $opening) && $this->appears($existing, $body)) {
            return [
                'keyword' => $existing,
                'strategy' => 'automatic',
                'source' => 'existing_article_metadata',
                'confidence' => 100,
                'reason' => 'The existing focus keyword is already natural in the title, opening, and body.',
            ];
        }

        $sourceTitles = collect((array) ($article['source_articles'] ?? $article['sources'] ?? []))
            ->map(static fn ($source): string => is_array($source) ? trim((string) ($source['title'] ?? '')) : '')
            ->filter()
            ->implode(' ');
        $candidates = [];
        $titleTokens = $this->tokens($title, true);

        for ($size = min(4, count($titleTokens)); $size >= 2; $size--) {
            for ($offset = 0; $offset <= count($titleTokens) - $size; $offset++) {
                $slice = array_slice($titleTokens, $offset, $size);
                while ($slice !== [] && $this->isStopWord($slice[0])) {
                    array_shift($slice);
                }
                while ($slice !== [] && $this->isStopWord($slice[array_key_last($slice)])) {
                    array_pop($slice);
                }
                if (count($slice) < 2 || $this->allStopWords($slice)) {
                    continue;
                }

                $candidate = $this->cleanPhrase(implode(' ', $slice));
                if ($candidate === '' || !$this->appears($candidate, $opening) || !$this->appears($candidate, $body)) {
                    continue;
                }

                $score = count($slice) * 20;
                $score += $this->appears($candidate, $description) ? 12 : 0;
                $score += $this->appears($candidate, $sourceTitles) ? 8 : 0;
                $score += max(0, 8 - $offset);
                $candidates[$candidate] = max($candidates[$candidate] ?? 0, $score);
            }
        }

        if ($candidates === []) {
            foreach ($titleTokens as $offset => $token) {
                if ($this->isStopWord($token) || mb_strlen($token) < 4 || !$this->appears($token, $opening)) {
                    continue;
                }
                $candidates[$token] = 20
                    + ($this->appears($token, $description) ? 6 : 0)
                    + ($this->appears($token, $sourceTitles) ? 4 : 0)
                    + max(0, 4 - $offset);
            }
        }

        arsort($candidates, SORT_NUMERIC);
        $keyword = (string) array_key_first($candidates);

        return [
            'keyword' => $keyword,
            'strategy' => 'automatic',
            'source' => $keyword === '' ? 'unresolved' : 'natural_draft_phrase',
            'confidence' => $keyword === '' ? 0 : min(100, (int) ($candidates[$keyword] ?? 0)),
            'reason' => $keyword === ''
                ? 'No phrase appeared naturally in both the title and first 100 words; no keyword was forced.'
                : 'Selected from a phrase already present in the title, opening, and body.',
        ];
    }

    /**
     * Summary: splits a text into words, with a number such as 7.2 as one word.
     * Issue: 7.2 became "7" and "2", so the opening no longer held the writer's phrase "WordPress 7.2" and the article went
     *   out with the phrase "WordPress" (article 13117, 2027-01-01).
     * Solution: a point between two digits stays inside its word. Comparing with the untouched opening would have left the
     *   candidates from the title without their version number.
     * Test: CampaignSeoFocusKeywordResolverTest::test_a_version_number_stays_in_the_phrase
     *
     * @return array<int, string>
     */
    private function tokens(string $value, bool $preserveCase = false): array
    {
        preg_match_all('/\p{L}\.(?:\p{L}\.)*|[\p{L}\p{N}]+(?:(?:[\'’\-]|(?<=\p{N})\.(?=\p{N}))[\p{L}\p{N}]+)*/u', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $matches);
        $tokens = array_values(array_filter(array_map('trim', (array) ($matches[0] ?? []))));

        return $preserveCase ? $tokens : array_map(static fn (string $token): string => mb_strtolower($token), $tokens);
    }

    private function appears(string $needle, string $haystack): bool
    {
        $needleTokens = $this->tokens($needle);
        if ($needleTokens === []) {
            return false;
        }

        // Exact punctuation and possessives must agree with the live analyzer.
        return preg_match('/(?<![\p{L}\p{N}])'.preg_quote($this->cleanPhrase($needle), '/').'(?![\p{L}\p{N}])/iu', $haystack) === 1;
    }

    private function cleanPhrase(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');
    }

    private function plainText(string $html): string
    {
        $spaced = preg_replace('/<\/(?:p|div|li|h[1-6]|blockquote|section|article)>|<br\s*\/?>/iu', ' ', $html) ?? $html;

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    private function isStopWord(string $word): bool
    {
        // CRITICAL — see BUGLOG.md CAMPAIGN-BUG-138. A token with no letters
        // ("15", "000") is never a keyword word on its own.
        if (preg_match('/\p{L}/u', $word) !== 1) {
            return true;
        }

        return in_array(Str::lower($word), self::STOP_WORDS, true);
    }

    /** @param array<int, string> $tokens */
    private function allStopWords(array $tokens): bool
    {
        return collect($tokens)->every(fn (string $token): bool => $this->isStopWord($token));
    }
}
