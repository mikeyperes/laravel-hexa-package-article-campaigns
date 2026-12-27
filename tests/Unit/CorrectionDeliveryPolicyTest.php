<?php

namespace Tests\Unit;

use hexa_package_article_campaigns\Refinement\CorrectionDeliveryPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** When a corrected article goes out, and which findings may stop it. */
final class CorrectionDeliveryPolicyTest extends TestCase
{
    /** Each saved state has one way out. */
    #[DataProvider('states')]
    public function test_the_delivery_action(?string $expected, string $status, string $postStatus, bool $hasPost, bool $draft, bool $first): void
    {
        $this->assertSame($expected, (new CorrectionDeliveryPolicy())->action($status, $postStatus, $hasPost, $draft, $first));
    }

    /** @return array<string, array<int, mixed>> */
    public static function states(): array
    {
        return [
            'live post' => ['redelivery', 'completed', 'publish', true, false, false],
            'post waiting for review' => ['redelivery', 'review', 'pending', true, false, false],
            'review without a post' => ['initial_delivery', 'review', 'pending', false, true, false],
            'failed draft' => ['initial_delivery', 'failed', '', false, true, false],
            'first draft' => ['initial_delivery', 'review', '', false, false, true],
            'plain draft' => [null, 'draft', '', false, true, false],
            'failed after posting' => [null, 'failed', 'draft', true, false, false],
        ];
    }

    /** A photo missing only because a check uploads nothing does not block the check (CAMPAIGN-BUG-199). */
    public function test_a_passed_featured_pick_clears_the_empty_photo_slot(): void
    {
        $findings = [['code' => 'featured_image_relevance'], ['code' => 'empty_body']];
        $policy = new CorrectionDeliveryPolicy();

        $this->assertSame(['empty_body'], array_column($policy->withoutMissingUploads($findings, [['slot' => 'featured', 'passed' => true]]), 'code'));
        $this->assertSame(['featured_image_relevance', 'empty_body'], array_column($policy->withoutMissingUploads($findings, [['slot' => 'featured', 'passed' => false]]), 'code'));
        $this->assertSame(['featured_image_relevance', 'empty_body'], array_column($policy->withoutMissingUploads($findings, []), 'code'));
    }

    /** The score shortfall is forgiven only when missing photos alone explain it (CAMPAIGN-BUG-200). */
    #[DataProvider('shortfalls')]
    public function test_the_score_shortfall(bool $blocks, array $changes, array $checks): void
    {
        $finding = $changes + ['code' => 'seo_target', 'score' => 79, 'target' => 80, 'asset_points_missing' => 6, 'checks' => ['content_assets']];

        $this->assertSame($blocks ? ['seo_target'] : [], array_column((new CorrectionDeliveryPolicy())->withoutMissingUploads([$finding], $checks), 'code'));
    }

    /** @return array<string, array{bool, array<string, mixed>, array<int, array<string, mixed>>}> */
    public static function shortfalls(): array
    {
        $passed = [['slot' => 'inline', 'passed' => true]];

        return [
            'photos explain it' => [false, [], $passed],
            'photos do not cover it' => [true, ['score' => 70], $passed],
            'something else is missing too' => [true, ['checks' => [['code' => 'content_assets'], ['code' => 'internal_links']]], $passed],
            'a pick failed' => [true, [], [...$passed, ['slot' => 'inline', 'passed' => false]]],
            'no picks' => [true, [], []],
            'no score given' => [true, ['score' => null], $passed],
        ];
    }

    /** A failed pick is named, and one with candidates still has to be chosen. */
    public function test_failed_picks_become_findings(): void
    {
        $findings = (new CorrectionDeliveryPolicy())->failedPhotoPicks([
            ['passed' => true], ['passed' => false, 'reason' => 'Too small.'], ['passed' => false, 'reason' => 'Choose one.', 'candidates' => []],
        ]);

        $this->assertSame([['code' => 'photo_pick_rejected', 'blocking' => true, 'message' => 'Too small.'], ['code' => 'photo_not_picked', 'blocking' => true, 'message' => 'Choose one.']], $findings);
    }
}
