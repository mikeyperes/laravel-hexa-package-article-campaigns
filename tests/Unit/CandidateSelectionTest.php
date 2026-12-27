<?php

namespace Tests\Unit;

use hexa_package_article_campaigns\Discovery\CandidateSelection;
use PHPUnit\Framework\TestCase;

/** The first pick decides the section and the event for the rest. */
final class CandidateSelectionTest extends TestCase
{
    private const EVENT = 'Acme Motors recalls popular electric truck over faulty brake sensors nationwide';

    /** The first story fixes section and event; an unrelated story never joins it. */
    public function test_the_first_pick_fixes_section_and_event(): void
    {
        $selection = new CandidateSelection(3, '', []);
        $this->assertTrue($selection->acceptsCategory('Business'));
        $this->assertTrue($selection->belongs(self::EVENT));
        $selection->add($this->row(self::EVENT), ['business']);

        $this->assertTrue($selection->acceptsCategory('Business'));
        $this->assertFalse($selection->acceptsCategory('Travel'));
        $this->assertTrue($selection->belongs(self::EVENT));
        $this->assertFalse($selection->belongs('City opens a new library downtown'));
        $this->assertSame(['query' => 'a search', 'category' => 'Business', 'selected_term' => 'Business', 'relevance_terms' => ['business'], 'source_mode' => 'keyword'], $selection->context());
        $this->assertSame(self::EVENT, $selection->articles()[0]['title']);
        $this->assertFalse($selection->isFull());
    }

    /** At least one story and never more than eight. */
    public function test_the_limit_is_kept_between_one_and_eight(): void
    {
        $one = new CandidateSelection(0, '', []);
        $many = new CandidateSelection(50, '', []);
        $this->assertFalse($one->isFull());
        $one->add($this->row(self::EVENT), []);
        $this->assertTrue($one->isFull());
        foreach (range(1, 7) as $unused) {
            $many->add($this->row(self::EVENT), []);
        }
        $this->assertFalse($many->isFull());
        $many->add($this->row(self::EVENT), []);
        $this->assertTrue($many->isFull());
    }

    /** A story another article already took, and one unrelated to the anchor, stay out. */
    public function test_taken_and_unrelated_stories_are_refused(): void
    {
        $selection = new CandidateSelection(1, 'Electric truck makers face brake questions', [self::EVENT]);

        $this->assertTrue($selection->isInFlight(self::EVENT));
        $this->assertFalse($selection->isInFlight('City opens a new library downtown'));
        $this->assertTrue($selection->belongs(self::EVENT));
        $this->assertFalse($selection->belongs('City opens a new library with news from this week'));
    }

    /** One candidate as the application stores it. */
    private function row(string $title): object
    {
        return (object) ['url' => 'https://news.test/x', 'title' => $title, 'description' => '', 'published_at' => '2026-12-26 08:00:00',
            'category_id' => 5, 'category_name' => 'Business', 'provider' => 'test', 'query' => 'a search'];
    }
}
