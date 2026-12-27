<?php

namespace hexa_package_article_campaigns\Policies;

/**
 * Rejects extracted pages that are not coherent article text before a paid
 * writer sees them. The policy is deterministic and publication-neutral.
 */
final class CampaignSourceContentPolicy
{
    /**
     * @param  array<string, mixed>  $source
     * @return array{accepted: bool, reason: ?string, details: array<string, int|float|string>}
     */
    public function inspect(array $source): array
    {
        $title = trim((string) ($source['title'] ?? ''));
        $url = trim((string) ($source['url'] ?? ''));
        $text = $this->plain((string) ($source['text'] ?? $source['content'] ?? ''));
        $tokens = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $wordCount = count($tokens);

        $durationCount = preg_match_all('/(?<!\d)(?:\d{1,2}:)?\d{1,2}:\d{2}(?!\d)/u', $text);
        $datedCardCount = preg_match_all(
            '/\b(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sept?(?:ember)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)\s+\d{1,2},\s+\d{4}\b/iu',
            $text,
        );
        $videoSurface = mb_strtolower($title.' '.$url);
        $videoCatalogue = $durationCount >= 6
            && ($durationCount / max(1, $wordCount)) >= 0.015
            && ($datedCardCount >= 4
                || str_contains($videoSurface, '/video')
                || preg_match('/\bvideos?\b/u', $videoSurface) === 1);

        $suspiciousCount = 0;
        foreach ($tokens as $token) {
            if (preg_match(
                '/[\x{FFFD}\x{0080}-\x{009F}]|(?:%[0-9a-f]{2}){2,}|\\\\u[0-9a-f]{4}|&#?x?[0-9a-f]{2,};|[a-z0-9+\/]{48,}={0,2}/iu',
                (string) $token,
            ) === 1) {
                $suspiciousCount++;
            }
        }
        $suspiciousRatio = $wordCount > 0 ? $suspiciousCount / $wordCount : 0.0;
        $corrupted = $suspiciousCount >= 12 && $suspiciousRatio >= 0.12;

        $headlineCoverage = $this->headlineCoverage($title, $tokens);
        // CRITICAL — see BUGLOG.md CAMPAIGN-BUG-107. A video page can extract
        // as a feed of unrelated headlines with the clip's one-line summary.
        $offTopicVideoPage = preg_match('~/videos?/~i', (string) parse_url($url, PHP_URL_PATH)) === 1
            && $headlineCoverage !== null
            && $headlineCoverage < 0.34;

        // CRITICAL — see BUGLOG.md CAMPAIGN-BUG-109. A paywalled page can
        // extract as a two-sentence teaser plus links to other stories.
        $paywallTeaser = preg_match('/subscription is required|already a subscriber|subscribe to continue|to continue reading|log in to keep reading|this content is (?:only )?(?:available )?(?:for|to) subscribers/i', $text) === 1
            && $headlineCoverage !== null
            && $headlineCoverage < 0.34;

        $reason = match (true) {
            $videoCatalogue => 'video_catalogue_not_article',
            $offTopicVideoPage => 'video_page_without_article_text',
            $paywallTeaser => 'paywall_teaser_not_article',
            $corrupted => 'encoded_or_corrupted_text',
            default => null,
        };

        return [
            'accepted' => $reason === null,
            'reason' => $reason,
            'details' => [
                'word_count' => $wordCount,
                'duration_markers' => $durationCount,
                'dated_cards' => $datedCardCount,
                'suspicious_tokens' => $suspiciousCount,
                'suspicious_ratio' => round($suspiciousRatio, 4),
                'headline_coverage' => $headlineCoverage === null ? 'n/a' : round($headlineCoverage, 2),
            ],
        ];
    }

    /** The article's own words: the text up to the writer's disclosure or biography. */
    public function articleText(string $extracted): string
    {
        return trim((string) preg_split(
            '/This article was written by|Analyst[\x{2019}\x{0027}]s Disclosure:|(?:^|\R)About the author\s*[:\r\n]/iu',
            trim($extracted),
            2,
        )[0]);
    }

    /** How many words a reader sees, without markup. */
    public function wordCount(string $text): int
    {
        return str_word_count(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Why a page that was read cannot be the source of an article, or null when it can:
     * not an article, too short for this campaign, or more than the writer can take.
     *
     * @return array{0: string, 1: string}|null a short code and the plain reason
     */
    public function refusal(string $url, string $title, string $text, int $minimumWords): ?array
    {
        $source = ['url' => $url, 'title' => $title, 'text' => $text];
        $inspection = $this->inspect($source);
        if (! $inspection['accepted']) {
            return [(string) $inspection['reason'], match ($inspection['reason']) {
                'video_catalogue_not_article' => 'The page is a list of videos, not an article.',
                'video_page_without_article_text' => 'The page is a video with a short caption and no article text.',
                'paywall_teaser_not_article' => 'Only a paywall teaser was readable; the article is behind a subscription.',
                'encoded_or_corrupted_text' => 'The page text came back garbled or encoded.',
                default => 'The page is not a readable article.',
            }];
        }
        $words = $this->wordCount($text);
        if ($words < $minimumWords) {
            return ['too_short', 'Only '.$words.' words of article text; this campaign needs at least '.$minimumWords.'.'];
        }
        if ((new CampaignSourcePacketBudgetPolicy())->fit([$source])['selected'] === []) {
            return ['too_long', 'The article text is '.mb_strlen($text).' characters, more than the writer can read at once.'];
        }

        return null;
    }

    /**
     * Share of 100-word chunks that mention at least two headline words, or
     * null when the page is too short or the headline too generic to judge.
     *
     * @param  array<int, string>  $tokens
     */
    private function headlineCoverage(string $title, array $tokens): ?float
    {
        $terms = array_values(array_unique(array_filter(
            preg_split('/[^a-z0-9]+/u', mb_strtolower($title)) ?: [],
            static fn (string $term): bool => strlen($term) > 3,
        )));
        $chunks = array_chunk($tokens, 100);
        if (count($terms) < 3 || count($chunks) < 3) {
            return null;
        }

        $covered = 0;
        foreach ($chunks as $chunk) {
            $haystack = ' '.mb_strtolower(implode(' ', $chunk)).' ';
            $hits = 0;
            foreach ($terms as $term) {
                if (preg_match('/\b'.preg_quote($term, '/').'\b/u', $haystack) === 1 && ++$hits >= 2) {
                    $covered++;
                    break;
                }
            }
        }

        return $covered / count($chunks);
    }

    private function plain(string $value): string
    {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
