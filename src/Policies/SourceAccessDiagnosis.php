<?php

namespace hexa_package_article_campaigns\Policies;

/**
 * CAMPAIGN-BUG-232: turns one failed source extraction into the exact rule
 * and a plain reason that says what the site answered and why the article
 * could not be read. Never "could not extract" alone.
 */
final class SourceAccessDiagnosis
{
    /**
     * @param  array<string, mixed>  $result  SourceExtractionService::extract() result
     * @return array{0: string, 1: string} [rule, reason]
     */
    public static function explain(array $result): array
    {
        $status = (int) ($result['http_status'] ?? data_get($result, 'fetch_info.http_status') ?? 0);
        $message = trim((string) ($result['message'] ?? ''));
        $code = trim((string) ($result['failure_code'] ?? ''));
        $method = trim((string) ($result['method_used'] ?? data_get($result, 'fetch_info.method') ?? ''));
        $tried = trim((string) ($result['fallback_tried'] ?? ''));
        $how = trim(implode(', ', array_filter([
            $method !== '' ? 'method '.$method : null,
            $tried !== '' ? 'tried '.$tried : null,
            isset($result['response_time']) ? $result['response_time'].' ms' : null,
        ])));
        $suffix = $how !== '' ? ' ('.$how.')' : '';
        $timedOut = preg_match('/timed? ?out|timeout|cURL error 28/i', $message) === 1;
        $connection = preg_match('/could not resolve|connection refused|cURL error (6|7|35|52|56)|SSL/i', $message) === 1;

        return match (true) {
            $code !== '' => [$code, ($message !== '' ? $message : 'Extraction stopped: '.$code).$suffix],
            in_array($status, [401, 403], true) => ['access_denied', "The site refused our request (HTTP {$status}), usually bot protection, a login wall or a paywall.".$suffix],
            $status === 202 || ($status >= 200 && $status < 300 && preg_match('/challenge|captcha|security verification|verify you are human|just a moment/i', $message) === 1)
                => ['bot_challenge', "The site answered with a bot-check page (HTTP {$status}) instead of the article.".$suffix],
            $status === 429 => ['rate_limited', 'The site is limiting our requests (HTTP 429, too many requests).'.$suffix],
            in_array($status, [404, 410], true) => ['page_not_found', "The article page no longer exists (HTTP {$status}).".$suffix],
            $status >= 500 => ['site_error', "The site returned a server error (HTTP {$status}).".$suffix],
            $timedOut => ['timeout', 'The site did not answer in time: '.$message.$suffix],
            $connection => ['connection_failed', 'We could not connect to the site: '.$message.$suffix],
            $status >= 300 && $status < 400 => ['redirect_loop', "The page kept redirecting (HTTP {$status}) and never reached the article.".$suffix],
            $status >= 200 && $status < 300 => ['no_article_text', "The page loaded (HTTP {$status}) but held no readable article text.".$suffix],
            default => ['unreadable', ($message !== '' ? $message : 'No response from the site.').$suffix],
        };
    }

    /** The exact rule behind a writer decline, from its reason text. */
    public static function writerRule(string $reason): string
    {
        return match (true) {
            str_starts_with($reason, 'Editorial assignment cannot proceed') => 'source_too_thin_for_word_range',
            preg_match('/^Publication failed at ([a-z_]+)/', $reason, $m) === 1 => 'publication_failed_'.$m[1],
            str_starts_with($reason, 'Article topic signals do not match') => 'publication_topic_check',
            str_starts_with($reason, 'Website unavailable') => 'site_unavailable',
            default => 'writer_declined',
        };
    }
}
