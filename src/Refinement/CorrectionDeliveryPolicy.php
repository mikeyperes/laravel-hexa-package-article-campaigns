<?php

namespace hexa_package_article_campaigns\Refinement;

use hexa_package_article_campaigns\Policies\CampaignModeResolver;

/** Whether a corrected article may go out, how, and which findings stop it. */
final class CorrectionDeliveryPolicy
{
    /** The article is published for the first time. */
    public const INITIAL = 'initial_delivery';

    /** The article already on WordPress is updated in place. */
    public const AGAIN = 'redelivery';

    /**
     * How a corrected article is delivered, or null when it is only saved.
     *
     * @param string $status the article's own status
     * @param string $postStatus the status of its WordPress post
     * @param bool $unpublishedDraft whether it is a campaign article with text, no post and no publication date
     * @param bool $firstDraft whether a chat has still to write its text
     */
    public function action(string $status, string $postStatus, bool $hasPost, bool $unpublishedDraft, bool $firstDraft): ?string
    {
        if (in_array($postStatus, ['publish', 'published'], true)) {
            return self::AGAIN;
        }

        // A post submitted for review is corrected in place on WordPress.
        if ($postStatus === CampaignModeResolver::REVIEW_POST_STATUS && $hasPost) {
            return self::AGAIN;
        }

        // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-154. A first delivery denied by
        // the editorial gate leaves the saved draft in review, not failed; it
        // must still deliver through the canonical pipeline once corrected.
        if (in_array($status, ['failed', 'review'], true) && $unpublishedDraft) {
            return self::INITIAL;
        }

        // A prepared chat-writer slot delivers its first draft the same way.
        return $firstDraft ? self::INITIAL : null;
    }

    /**
     * Findings that stop a correction.
     *
     * CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-216. A chat first draft is blocked
     * only by blocking findings: it faces the same publication rules as an API
     * draft, where the campaign's SEO aim is advice. A correction of a written
     * article is blocked by every finding it introduces, but not by a warning
     * (blocking=false) the article already had: a photo swap must not wait on an
     * older SEO note.
     *
     * @param array<int, array<string, mixed>> $findings after the correction
     * @param array<int, array<string, mixed>> $findingsBefore
     * @return array<int, array<string, mixed>>
     */
    public function blocking(array $findings, array $findingsBefore, bool $firstDraft): array
    {
        $blocks = static fn (array $finding): bool => ($finding['blocking'] ?? true) !== false;
        if ($firstDraft) {
            return array_values(array_filter($findings, $blocks));
        }
        $existingWarnings = array_column(array_filter($findingsBefore, static fn (array $finding): bool => ! $blocks($finding)), 'code');

        return array_values(array_filter(
            $findings,
            static fn (array $finding): bool => $blocks($finding) || ! in_array($finding['code'] ?? null, $existingWarnings, true),
        ));
    }

    /**
     * One blocking finding for every photo pick that failed its own check.
     *
     * @param array<int, array<string, mixed>> $photoChecks
     * @return array<int, array<string, mixed>>
     */
    public function failedPhotoPicks(array $photoChecks): array
    {
        $findings = [];
        foreach ($photoChecks as $check) {
            if (! $check['passed']) {
                $findings[] = ['code' => isset($check['candidates']) ? 'photo_not_picked' : 'photo_pick_rejected', 'blocking' => true, 'message' => $check['reason']];
            }
        }

        return $findings;
    }

    /**
     * The findings that count in a check, which uploads no photo: those caused only by the
     * missing uploads are left to the real submit.
     *
     * @param array<int, array<string, mixed>> $findings
     * @param array<int, array<string, mixed>> $photoChecks
     * @return array<int, array<string, mixed>>
     */
    public function withoutMissingUploads(array $findings, array $photoChecks): array
    {
        $passed = array_filter($photoChecks, static fn (array $check): bool => ! empty($check['passed']));
        // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-199. A check uploads no media,
        // so the stored featured photo is still empty; when the featured pick
        // passed its own check, that empty slot is not a blocker here. The real
        // submit still runs featured_image_relevance on the uploaded photo.
        if (in_array('featured', array_column($passed, 'slot'), true)) {
            $findings = array_values(array_filter($findings, static fn (array $finding): bool => ($finding['code'] ?? '') !== 'featured_image_relevance'));
        }
        // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-200. The draft SEO estimate also
        // scores the not-yet-uploaded photos as missing (content_assets). When every
        // pick passed and those points alone cover the shortfall, it does not block
        // the check; the real submit re-scores with the uploaded photos.
        if ($photoChecks !== [] && count($passed) === count($photoChecks)) {
            $findings = array_values(array_filter($findings, static function (array $finding): bool {
                if (($finding['code'] ?? '') !== 'seo_target' || ! isset($finding['score'], $finding['target'])) {
                    return true;
                }
                $otherRequired = array_filter(
                    (array) ($finding['checks'] ?? []),
                    static fn ($check): bool => (is_array($check) ? ($check['code'] ?? '') : (string) $check) !== 'content_assets',
                );

                return $otherRequired !== []
                    || (int) $finding['score'] + (int) ($finding['asset_points_missing'] ?? 0) < (int) $finding['target'];
            }));
        }

        return $findings;
    }
}
