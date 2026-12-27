<?php

namespace Tests\Unit;

use Carbon\Carbon;
use hexa_package_article_campaigns\Data\SourceClassification;
use hexa_package_article_campaigns\Discovery\CandidateRanking;
use hexa_package_article_campaigns\Discovery\HomepageCategorySearchPolicy;
use hexa_package_article_campaigns\Policies\CampaignNegativeTopicMatcher;
use hexa_package_article_campaigns\Policies\CandidateRejectionPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Every reason a candidate story is refused before, by and without its verdict. */
final class CandidateRejectionPolicyTest extends TestCase
{
    private const DEFINITION = ['fingerprint' => 'test', 'homepage_url' => 'https://www.publication.test/', 'categories' => []];

    /** One fixed day, so ages never drift. */
    protected function setUp(): void
    {
        Carbon::setTestNow('2026-12-26 12:00:00');
    }

    /** Puts the real clock back. */
    protected function tearDown(): void
    {
        Carbon::setTestNow();
    }

    /** The free checks name the first thing wrong with a story. */
    #[DataProvider('basicCases')]
    public function test_basic_checks(array $changes, ?string $expected, bool $listing = false, array $category = []): void
    {
        $story = $changes + ['url' => 'https://news.test/2026/12/economy-grows', 'title' => 'Economy grows', 'published_at' => '2026-12-25 08:00:00'];

        $this->assertSame($expected, $this->policy()->basic($story, $category, ['lottery'], self::DEFINITION, $listing));
    }

    /** @return array<string, array<int, mixed>> */
    public static function basicCases(): array
    {
        return [
            'a normal story' => [[], null],
            'a list page' => [[], 'invalid_or_listing_url', true],
            'not a web address' => [['url' => 'ftp://news.test/x'], 'invalid_or_listing_url'],
            'live coverage by address' => [['url' => 'https://news.test/live-updates/storm'], 'rolling_live_coverage'],
            'live coverage by title' => [['title' => 'Storm: as it happened'], 'rolling_live_coverage'],
            'our own site' => [['url' => 'https://publication.test/story'], 'own_publication'],
            'no title' => [['title' => ' '], 'missing_title'],
            'too old for news' => [['published_at' => '2026-12-11 08:00:00'], 'missing_or_stale_date'],
            'old but evergreen' => [['published_at' => '2026-01-01 08:00:00'], null, false, ['content_mode' => 'evergreen']],
            'undated but evergreen' => [['published_at' => null], null, false, ['content_mode' => 'evergreen']],
            'dated in the future' => [['published_at' => '2026-12-27 08:00:00'], 'missing_or_stale_date', false, ['content_mode' => 'evergreen']],
            'an excluded topic' => [['title' => 'Lottery winner found'], 'negative_topic'],
        ];
    }

    /** A verdict decides fit first, then the section. */
    public function test_a_verdict_decides_the_section(): void
    {
        $fits = new SourceClassification('Business', true, '', '');

        $this->assertNull($this->policy()->byVerdict($fits, ['name' => 'Business']));
        $this->assertSame('category_mismatch', $this->policy()->byVerdict($fits, ['name' => 'Travel']));
        $this->assertSame('publication_fit_rejected', $this->policy()->byVerdict(new SourceClassification('Business', false, '', ''), ['name' => 'Business']));
    }

    /** Without a verdict the section's words decide, and stock tips stay out of other sections. */
    public function test_words_decide_when_there_is_no_verdict(): void
    {
        $story = ['url' => 'https://news.test/x', 'title' => 'Retailer earnings beat forecasts'];

        $this->assertNull($this->policy()->byWords($story, ['name' => 'Business', 'terms' => ['retailer']], self::DEFINITION));
        $this->assertSame('category_mismatch', $this->policy()->byWords($story, ['name' => 'Travel', 'terms' => ['airline']], self::DEFINITION));
        $this->assertSame('financial_analysis_outside_financial_category', $this->policy()->byWords($story, ['name' => 'Fashion', 'terms' => ['retailer']], self::DEFINITION));
    }

    /** An evergreen section has the loosest date rule; otherwise the first section stands for all. */
    public function test_the_loosest_section(): void
    {
        $this->assertSame(2, $this->policy()->loosestCategory([['id' => 1], ['id' => 2, 'content_mode' => 'evergreen']])['id']);
        $this->assertSame(1, $this->policy()->loosestCategory([['id' => 1], ['id' => 2]])['id']);
        $this->assertSame([], $this->policy()->loosestCategory([]));
    }

    /** The policy with its real parts. */
    private function policy(): CandidateRejectionPolicy
    {
        return new CandidateRejectionPolicy(new HomepageCategorySearchPolicy(), new CampaignNegativeTopicMatcher(), new CandidateRanking());
    }
}
