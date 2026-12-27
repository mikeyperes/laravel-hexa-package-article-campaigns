<?php

namespace Tests\Unit;

use Carbon\Carbon;
use hexa_package_article_campaigns\Discovery\CandidateRanking;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

/** The age limit and the order in which a campaign looks at its candidates. */
final class CandidateRankingTest extends TestCase
{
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

    /** Without a coverage focus the order stays as given and news ages out after 14 days. */
    public function test_an_ordinary_campaign_keeps_the_given_order(): void
    {
        $rows = new Collection([$this->row(1, 'https://a.test/1', '2026-12-20'), $this->row(2, 'https://b.test/2', '2026-12-25')]);
        $definition = ['fingerprint' => 'plain', 'categories' => [['id' => 7, 'content_mode' => 'evergreen'], ['id' => 8]]];

        $this->assertSame([1, 2], (new CandidateRanking())->prioritize($rows, $definition)->pluck('id')->all());
        $this->assertSame(14, (new CandidateRanking())->freshnessDays($definition));
        $this->assertSame([7], (new CandidateRanking())->evergreenCategoryIds($definition));
    }

    /** A coverage focus puts recent first, then its publishers in order, then the newest. */
    public function test_a_coverage_focus_orders_by_age_group_publisher_and_date(): void
    {
        $definition = ['fingerprint' => 'focus', 'categories' => [], 'coverage_focus' => [
            'label' => 'Business fraud', 'event_terms' => ['fraud'], 'recent_days' => 7, 'fallback_days' => 60,
            'preferred_domains' => ['first.com', 'second.com'],
            'lanes' => [['category_id' => 5, 'terms' => ['fraud'], 'queries' => ['fraud case']]],
        ]];
        $rows = new Collection([
            $this->row(1, 'https://first.com/old', '2026-11-20'),
            $this->row(2, 'https://other.com/new', '2026-12-26'),
            $this->row(3, 'https://second.com/new', '2026-12-22'),
            $this->row(4, 'https://www.first.com/new', '2026-12-21'),
            $this->row(5, 'https://first.com/newer', '2026-12-24'),
        ]);

        $this->assertSame([5, 4, 3, 2, 1], (new CandidateRanking())->prioritize($rows, $definition)->pluck('id')->all());
        $this->assertSame(60, (new CandidateRanking())->freshnessDays($definition));
    }

    /** One candidate as the application hands it over. */
    private function row(int $id, string $url, string $date): object
    {
        return (object) ['id' => $id, 'url' => $url, 'published_at' => $date.' 08:00:00'];
    }
}
