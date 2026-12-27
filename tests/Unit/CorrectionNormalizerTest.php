<?php

namespace Tests\Unit;

use hexa_package_article_campaigns\Contracts\CorrectionTarget;
use hexa_package_article_campaigns\Refinement\CorrectionNormalizer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** What a sent correction becomes, for an article the package knows only through its contract. */
final class CorrectionNormalizerTest extends TestCase
{
    /** Texts are trimmed, counted and copied to every current search field. */
    public function test_a_correction_updates_every_current_copy(): void
    {
        [$changes, $ids] = (new CorrectionNormalizer())->normalize([
            'body' => ' <p>Three plain words</p> ', 'excerpt' => 'Short.', 'tags' => [' One ', 'One', ''],
            'post_summary' => ['A & B'], 'seo' => ['focus_keyword' => 'phrase', 'seo_description' => 'About it.', 'slug' => 'My Slug'],
        ], $this->target());

        $this->assertSame([5], $ids);
        $this->assertSame(3, $changes['word_count']);
        $this->assertSame(['One'], $changes['tags']);
        $this->assertArrayNotHasKey('categories', $changes);
        $this->assertSame('<ul><li>A &amp; B</li></ul>', $changes['seo_data']['post_summary']);
        $this->assertSame(['phrase', 'phrase'], [$changes['seo_data']['seo_focus_keyword'], $changes['seo_data']['campaign_seo']['fields']['focus_keyword']]);
        $this->assertSame(['my-slug', 'my-slug'], [$changes['seo_data']['slug_intent'], $changes['seo_data']['campaign_seo']['fields']['slug']]);
        $this->assertSame(['About it.', 'Short.', 'kept'], [$changes['seo_data']['description'], $changes['seo_data']['excerpt'], $changes['seo_data']['other']]);
    }

    /** A campaign without tags drops whatever the writer sent. */
    public function test_a_campaign_without_tags_clears_them(): void
    {
        $this->assertSame([], (new CorrectionNormalizer())->normalize(['tags' => ['a', 'b', 'c', 'd']], $this->target(tagsDisabled: true))[0]['tags']);
    }

    /** A first draft must name its subject, and a named subject must be found in the text. */
    public function test_a_first_draft_needs_a_subject_that_is_in_the_text(): void
    {
        $named = (new CorrectionNormalizer())->normalize(['body' => 'Ann Lee wins', 'primary_subject' => ['name' => 'Ann Lee', 'url' => 'https://ann.test']], $this->target(firstDraft: true))[0];
        $this->assertSame('<a>Ann Lee</a> wins', $named['body']);
        $this->assertSame('Ann Lee', $named['seo_data']['primary_subject']['name']);

        foreach ([['body' => 'x'], ['body' => 'x', 'primary_subject' => ['name' => 'Ann Lee', 'url' => 'https://ann.test']]] as $draft) {
            try {
                (new CorrectionNormalizer())->normalize($draft, $this->target(firstDraft: true));
                $this->fail('An incomplete first draft was accepted.');
            } catch (InvalidArgumentException $refused) {
                $this->assertStringContainsString('primary_subject', $refused->getMessage());
            }
        }
    }

    /** A stand-in for a saved article in section 5. */
    private function target(bool $firstDraft = false, bool $tagsDisabled = false): CorrectionTarget
    {
        $target = $this->createStub(CorrectionTarget::class);
        $target->method('categories')->willReturn(['Business']);
        $target->method('seoData')->willReturn(['other' => 'kept', 'campaign_seo' => ['fields' => ['slug' => 'old']]]);
        $target->method('body')->willReturn('');
        $target->method('isFirstDraft')->willReturn($firstDraft);
        $target->method('tagsDisabled')->willReturn($tagsDisabled);
        $target->method('eligibleCategoryIds')->willReturn([5]);
        $target->method('linkSubject')->willReturnCallback(static fn (mixed $declared, string $body): array => [
            'subject' => is_array($declared) ? $declared : null, 'html' => str_replace('Ann Lee', '<a>Ann Lee</a>', $body), 'linked' => str_contains($body, 'Ann Lee'),
        ]);

        return $target;
    }
}
