<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** CAMPAIGN-BUG-261: searches that ask for press releases never run before a campaign's real topics. */
final class PressReleaseSearchOrderTest extends TestCase
{
    /** The planner orders by this rule after its round robin; the rule is checked where it is written. */
    public function test_press_release_searches_run_last(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2).'/src/Discovery/HomepageCategoryQueryPlanner.php');
        $this->assertSame(1, preg_match("/preg_match\('(.+?)', \\\$item\['query'\]\)/", $source, $rule));
        $release = static fn (string $query): bool => preg_match($rule[1], $query) === 1;

        $this->assertTrue($release('women business leadership press release'));
        $this->assertTrue($release('business press releases'));
        $this->assertFalse($release('women executives promoted'));
        $this->assertLessThan(strpos($source, 'array_filter($planned, $release)'), strpos($source, '! $release($item)'));
        $this->assertStringContainsString('array_slice($planned, 0, $limit)', $source);
    }
}
