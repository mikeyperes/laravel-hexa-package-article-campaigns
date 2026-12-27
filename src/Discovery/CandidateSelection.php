<?php

namespace hexa_package_article_campaigns\Discovery;

use hexa_package_article_campaigns\Policies\CampaignEventDuplicatePolicy;
use Illuminate\Support\Str;

/**
 * The stories picked for one article. The first pick fixes the section and the
 * event; every later pick must tell the same event in the same section.
 */
final class CandidateSelection
{
    /** An article is never built from more sources than this. */
    private const MAXIMUM_SOURCES = 8;

    /** @var array<int, array<string, mixed>> the picked stories, first pick first */
    private array $articles = [];

    /** @var array<string, mixed> the search and section of the picks */
    private array $context = ['query' => '', 'category' => null, 'selected_term' => null, 'relevance_terms' => []];

    /**
     * @param int $limit how many stories the article wants
     * @param string $anchor a headline the picks must relate to, or empty for none
     * @param array<int, string> $inFlightTitles stories other running articles already took
     */
    public function __construct(
        private readonly int $limit,
        private readonly string $anchor,
        private readonly array $inFlightTitles,
        private readonly CampaignEventDuplicatePolicy $events = new CampaignEventDuplicatePolicy(),
    ) {
    }

    /** Whether the section is still open, or already the one of the first pick. */
    public function acceptsCategory(string $category): bool
    {
        return $this->context['category'] === null || $category === $this->context['category'];
    }

    /** Whether another running article already tells this event. */
    public function isInFlight(string $title): bool
    {
        foreach ($this->inFlightTitles as $taken) {
            if ($this->events->sameEvent($title, $taken)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the headline tells the first pick's event and relates to the anchor story. */
    public function belongs(string $title): bool
    {
        if ($this->articles !== [] && ! $this->events->sameEvent($this->articles[0]['title'], $title)) {
            return false;
        }

        return $this->anchor === '' || $this->relatesToAnchor($title);
    }

    /**
     * Picks a story.
     *
     * @param object $row a candidate with url, title, description, published_at, provider, query and its section
     * @param array<int, string> $terms the section's words, kept for the later checks
     */
    public function add(object $row, array $terms): void
    {
        $this->context = [
            'query' => $row->query, 'category' => $row->category_name, 'selected_term' => $row->category_name,
            'relevance_terms' => $terms, 'source_mode' => 'keyword',
        ];
        $this->articles[] = [
            'url' => $row->url, 'title' => $row->title, 'description' => $row->description,
            'published_at' => $row->published_at, 'category_id' => $row->category_id, 'provider' => $row->provider,
        ];
    }

    /** Whether the article has all the stories it wants. */
    public function isFull(): bool
    {
        return count($this->articles) >= min(self::MAXIMUM_SOURCES, max(1, $this->limit));
    }

    /** @return array<int, array<string, mixed>> */
    public function articles(): array
    {
        return $this->articles;
    }

    /** @return array<string, mixed> */
    public function context(): array
    {
        return $this->context;
    }

    /** Two shared words longer than three letters, leaving out filler, make two headlines related. */
    private function relatesToAnchor(string $title): bool
    {
        $words = static fn (string $headline): array => array_filter(
            array_unique(preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($headline))) ?: []),
            static fn (string $word): bool => strlen($word) > 3
                && ! in_array($word, ['news', 'with', 'from', 'that', 'this', 'after', 'their'], true),
        );

        return count(array_intersect($words($this->anchor), $words($title))) >= 2;
    }
}
