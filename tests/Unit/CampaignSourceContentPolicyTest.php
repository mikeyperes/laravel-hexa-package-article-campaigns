<?php

namespace Tests\Unit;

use hexa_package_article_campaigns\Policies\CampaignSourceContentPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Which read pages may become the source of an article, and the reason given for the others. */
final class CampaignSourceContentPolicyTest extends TestCase
{
    private const SENTENCE = 'Officials said the company reported its results on Monday and outlined plans for the coming year. ';

    /** Everything after a disclosure or a writer's biography is not the article. */
    public function test_the_biography_and_disclosure_are_left_out(): void
    {
        $policy = new CampaignSourceContentPolicy();

        $this->assertSame('The story.', $policy->articleText(" The story.\nAbout the author: She writes. "));
        $this->assertSame('The story.', $policy->articleText('The story. This article was written by a team.'));
        $this->assertSame('The story.', $policy->articleText('The story. Analyst’s Disclosure: none.'));
        $this->assertSame('A book About the author of plays', $policy->articleText('A book About the author of plays'));
    }

    /** Markup does not count as words. */
    public function test_words_are_counted_without_markup(): void
    {
        $this->assertSame(3, (new CampaignSourceContentPolicy())->wordCount('<p>Three plain words</p>'));
    }

    /** Each unusable page is refused with its own code and a sentence a person can read. */
    #[DataProvider('pages')]
    public function test_unusable_pages_are_refused(string $text, ?string $code): void
    {
        $refusal = (new CampaignSourceContentPolicy())->refusal('https://news.test/story', 'Quarterly manufacturing numbers surprise analysts', $text, 100);

        $this->assertSame($code, $refusal[0] ?? null);
        if ($code !== null) {
            $this->assertStringEndsWith('.', $refusal[1]);
        }
    }

    /** @return array<string, array{string, string|null}> */
    public static function pages(): array
    {
        return [
            'an article' => [str_repeat(self::SENTENCE, 30), null],
            'too short' => [self::SENTENCE, 'too_short'],
            'too long' => [str_repeat(self::SENTENCE, 4000), 'too_long'],
            'a video list' => [str_repeat('Clip title 12:34 Jan 4, 2026 ', 60), 'video_catalogue_not_article'],
            'a paywall teaser' => ['A subscription is required. '.str_repeat('Unrelated words about gardens and weather today. ', 80), 'paywall_teaser_not_article'],
            'garbled text' => [str_repeat('%C3%A9%C3%A8%C3%AA garbled ', 40), 'encoded_or_corrupted_text'],
        ];
    }
}
