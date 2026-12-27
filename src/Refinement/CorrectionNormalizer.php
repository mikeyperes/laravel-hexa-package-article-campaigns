<?php

namespace hexa_package_article_campaigns\Refinement;

use hexa_package_article_campaigns\Contracts\CorrectionTarget;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Turns the correction a reviewer or chat writer sends into the exact article
 * fields to save, or refuses it with the reason. It saves nothing itself.
 */
final class CorrectionNormalizer
{
    /** Everything a correction may contain. */
    private const FIELDS = [
        'title', 'body', 'excerpt', 'categories', 'tags', 'seo', 'inline_photo_searches', 'initial_featured_photo_search',
        'featured_photo_search', 'featured_photo_pick', 'primary_subject', 'primary_subject_people',
    ];

    /** Everything its search section may contain. */
    private const SEO_FIELDS = ['seo_title', 'seo_description', 'focus_keyword', 'slug', 'post_summary', 'post_faqs', 'post_faq_items', 'faqs'];

    /**
     * The article fields to save and the WordPress section they go in.
     *
     * @param array<string, mixed> $requested the correction as it was sent
     * @return array{0: array<string, mixed>, 1: array<int, int>}
     */
    public function normalize(array $requested, CorrectionTarget $target): array
    {
        $requested = $this->foldGenerationMetadata($requested);
        $unknown = array_values(array_diff(array_keys($requested), self::FIELDS));
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unsupported correction fields: '.implode(', ', $unknown).'.');
        }
        $this->assertPhotoRequests($requested);

        $changes = $this->text($requested);
        [$categories, $categoryIds] = $this->category($requested, $target);
        if (array_key_exists('categories', $requested)) {
            $changes['categories'] = $categories;
        }
        $changes = $this->withTags($changes, $requested, $target);
        $changes = $this->withSeo($changes, $requested, $target);
        $changes = $this->withSubject($changes, $requested, $target);

        return [$changes, $categoryIds];
    }

    /**
     * Trimmed, distinct, nonempty text values.
     *
     * @return array<int, string>
     */
    public static function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $item): string => is_scalar($item) ? trim((string) $item) : '',
            $value,
        ), static fn (string $item): bool => $item !== '')));
    }

    /** Refuses photo requests that contradict each other or are not usable searches. */
    private function assertPhotoRequests(array $requested): void
    {
        if (array_key_exists('initial_featured_photo_search', $requested)) {
            $search = $requested['initial_featured_photo_search'];
            if (! is_string($search) || trim($search) === '' || mb_strlen($search) > 200
                || ! is_array($requested['inline_photo_searches'] ?? null)) {
                throw new InvalidArgumentException('Initial featured search requires a nonempty search of at most 200 characters and inline_photo_searches.');
            }
        }
        if (array_key_exists('featured_photo_search', $requested)) {
            $search = $requested['featured_photo_search'];
            if (! is_string($search) || trim($search) === '' || mb_strlen($search) > 200) {
                throw new InvalidArgumentException('Featured replacement search must contain 1–200 characters.');
            }
            if (array_key_exists('initial_featured_photo_search', $requested)) {
                throw new InvalidArgumentException('Use either initial_featured_photo_search or featured_photo_search, not both.');
            }
        }
        if (array_key_exists('featured_photo_pick', $requested)
            && ! array_key_exists('initial_featured_photo_search', $requested)
            && ! array_key_exists('featured_photo_search', $requested)) {
            throw new InvalidArgumentException('featured_photo_pick requires initial_featured_photo_search or featured_photo_search (the search that found it).');
        }
        // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-213. A single object is an array in
        // PHP but not a list; it reached the photo check and failed with a TypeError.
        if (array_key_exists('inline_photo_searches', $requested)
            && (! is_array($requested['inline_photo_searches']) || ! array_is_list($requested['inline_photo_searches']))) {
            throw new InvalidArgumentException('inline_photo_searches must be a JSON list [ {...}, ... ] of image searches, even for one photo.');
        }
    }

    /** @return array<string, mixed> the corrected title, body, excerpt and word count */
    private function text(array $requested): array
    {
        $changes = [];
        foreach (['title', 'body', 'excerpt'] as $field) {
            if (! array_key_exists($field, $requested)) {
                continue;
            }
            if (! is_string($requested[$field]) || trim($requested[$field]) === '') {
                throw new InvalidArgumentException($field.' must be a nonempty string.');
            }
            $changes[$field] = trim($requested[$field]);
        }
        if (array_key_exists('body', $changes)) {
            $changes['word_count'] = str_word_count(strip_tags($changes['body']));
        }

        return $changes;
    }

    /**
     * The one section the article goes in, corrected or as saved.
     *
     * @return array{0: array<int, string>, 1: array<int, int>}
     */
    private function category(array $requested, CorrectionTarget $target): array
    {
        $categories = self::stringList(array_key_exists('categories', $requested) ? $requested['categories'] : $target->categories());
        if (count($categories) !== 1) {
            throw new InvalidArgumentException('Campaign correction requires exactly one category.');
        }
        $categoryIds = $target->eligibleCategoryIds($categories);
        if (count($categoryIds) !== 1) {
            throw new InvalidArgumentException('Correction category must match one eligible category in the campaign SMP manifest.');
        }

        return [$categories, $categoryIds];
    }

    /** Adds one to three tags, or clears them for a campaign that publishes without tags. */
    private function withTags(array $changes, array $requested, CorrectionTarget $target): array
    {
        if ($target->tagsDisabled()) {
            // tag_count 0 turns tags off for the campaign: any tag the writer
            // returned is dropped and saved tags are cleared.
            $changes['tags'] = [];
        } elseif (array_key_exists('tags', $requested)) {
            $tags = self::stringList($requested['tags']);
            if ($tags === [] || count($tags) > 3) {
                throw new InvalidArgumentException('Correction tags must contain between one and three values.');
            }
            $changes['tags'] = $tags;
        }

        return $changes;
    }

    /** Adds the search fields and keeps every copy of them that is read later in step. */
    private function withSeo(array $changes, array $requested, CorrectionTarget $target): array
    {
        if (array_key_exists('seo', $requested)) {
            if (! is_array($requested['seo'])) {
                throw new InvalidArgumentException('seo must be an object.');
            }
            $unknownSeo = array_values(array_diff(array_keys($requested['seo']), self::SEO_FIELDS));
            if ($unknownSeo !== []) {
                throw new InvalidArgumentException('Unsupported SEO correction fields: '.implode(', ', $unknownSeo).'.');
            }
            $seo = $target->seoData();
            foreach ($requested['seo'] as $key => $value) {
                if (in_array($key, ['post_faq_items', 'faqs'], true)) {
                    if (! is_array($value)) {
                        throw new InvalidArgumentException($key.' must be an array.');
                    }
                } elseif (! is_string($value) || trim($value) === '') {
                    throw new InvalidArgumentException($key.' must be a nonempty string.');
                }
                $seo[$key] = $key === 'slug'
                    ? $this->normalizeSlugCorrection($value)
                    : (is_string($value) ? trim($value) : $value);
            }
            $changes['seo_data'] = $this->synchronizeCurrentSeoTextAliases($seo, $requested['seo']);
        }

        // Keep aliases consumed by downstream delivery consistent with the
        // reviewed fields instead of retaining stale generated descriptions.
        if (isset($changes['excerpt'])) {
            $changes['seo_data'] = array_replace((array) ($changes['seo_data'] ?? $target->seoData()), [
                'excerpt' => $changes['excerpt'],
            ]);
        }
        if (isset($requested['seo']['seo_description'])) {
            $changes['seo_data']['meta_description'] = trim($requested['seo']['seo_description']);
            $changes['seo_data']['description'] = trim($requested['seo']['seo_description']);
        }
        if (isset($requested['seo']['focus_keyword'])) {
            // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-029. The audit and
            // delivery paths consume different current-keyword aliases, so a
            // reviewed correction must update them atomically.
            $changes['seo_data'] = $this->synchronizeFocusKeywordAliases(
                (array) $changes['seo_data'],
                trim($requested['seo']['focus_keyword']),
            );
        }
        if (isset($requested['seo']['slug'])) {
            // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-027. Saved unpublished
            // articles must be able to satisfy the same reviewed permalink
            // policy that blocked their original delivery.
            $changes['seo_data']['slug_intent'] = $changes['seo_data']['slug'];
            if (is_array($changes['seo_data']['campaign_seo'] ?? null)) {
                $changes['seo_data']['campaign_seo']['fields'] = array_replace(
                    (array) ($changes['seo_data']['campaign_seo']['fields'] ?? []),
                    ['slug' => $changes['seo_data']['slug']],
                );
            }
        }

        return $changes;
    }

    /** Records who or what the article is about, links its first mention, and names the people shown. */
    private function withSubject(array $changes, array $requested, CorrectionTarget $target): array
    {
        // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-121. A first draft states its
        // primary subject (or null for a general topic) so Publish can link
        // its first mention and show a photo of it.
        if ($target->isFirstDraft() && ! array_key_exists('primary_subject', $requested)) {
            throw new InvalidArgumentException('A chat-writer first draft must include primary_subject: {name, url} for an article about one person, organization, product or place, or null.');
        }
        if (array_key_exists('primary_subject', $requested)) {
            $link = $target->linkSubject($requested['primary_subject'], (string) ($changes['body'] ?? $target->body()));
            if ($requested['primary_subject'] !== null && $link['subject'] === null) {
                throw new InvalidArgumentException('primary_subject must be null or {name, url} with a name of 1–120 characters.');
            }
            if ($link['subject'] !== null && $link['subject']['url'] !== null) {
                if (! $link['linked']) {
                    throw new InvalidArgumentException('primary_subject.name must appear exactly as written in a body paragraph, outside headings and other links.');
                }
                $changes['body'] = $link['html'];
            }
            $changes['seo_data'] = array_replace((array) ($changes['seo_data'] ?? $target->seoData()), [
                'primary_subject' => $link['subject'],
            ]);
        }
        if (array_key_exists('primary_subject_people', $requested)) {
            $people = $requested['primary_subject_people'];
            if (! is_array($people) || ! array_is_list($people) || count($people) > 2
                || array_filter($people, static fn ($name): bool => ! is_string($name) || trim($name) === '' || mb_strlen($name) > 120) !== []) {
                throw new InvalidArgumentException('primary_subject_people must be a list of 0–2 full names.');
            }
            $changes['seo_data'] = array_replace((array) ($changes['seo_data'] ?? $target->seoData()), [
                'primary_subject_people' => array_values(array_map('trim', $people)),
            ]);
        }

        return $changes;
    }

    /**
     * CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-215. The chat writer's own
     * generation request asks for post_summary and faqs at the top level, so
     * the packet accepts them there and files them under seo, where they live.
     *
     * @param array<string, mixed> $requested
     * @return array<string, mixed>
     */
    private function foldGenerationMetadata(array $requested): array
    {
        foreach (['post_summary', 'faqs'] as $key) {
            if (! array_key_exists($key, $requested)) {
                continue;
            }
            if (is_array($requested['seo'] ?? null) && array_key_exists($key, $requested['seo'])) {
                throw new InvalidArgumentException($key.' is given both at the top level and inside seo; send it once.');
            }
            if (array_key_exists('seo', $requested) && ! is_array($requested['seo'])) {
                throw new InvalidArgumentException('seo must be an object.');
            }
            $requested['seo'] = (array) ($requested['seo'] ?? []);
            // A summary sentence list is stored as the same <ul> the API path saves.
            $requested['seo'][$key] = $key === 'post_summary' && is_array($requested[$key])
                ? '<ul>'.implode('', array_map(static fn ($line): string => '<li>'.e(trim((string) $line)).'</li>', $requested[$key])).'</ul>'
                : $requested[$key];
            unset($requested[$key]);
        }

        return $requested;
    }

    /** Writes one focus phrase to every current copy of it. @param array<string, mixed> $seo */
    private function synchronizeFocusKeywordAliases(array $seo, string $keyword): array
    {
        $seo['focus_keyword'] = $keyword;
        $seo['seo_focus_keyword'] = $keyword;
        data_set($seo, 'campaign_seo.fields.focus_keyword', $keyword);

        return $seo;
    }

    /**
     * Keep the current audit and delivery aliases aligned without rewriting
     * historical generation or delivery evidence.
     *
     * @param array<string, mixed> $seo
     * @param array<string, mixed> $requested
     * @return array<string, mixed>
     */
    private function synchronizeCurrentSeoTextAliases(array $seo, array $requested): array
    {
        // CRITICAL — see the Publish application’s BUGLOG.md CAMPAIGN-BUG-033. ArticleAuditReport gives
        // current campaign_seo fields precedence over the top-level aliases.
        // A reviewed correction must therefore update both current surfaces.
        $fields = (array) data_get($seo, 'campaign_seo.fields', []);
        if (isset($requested['seo_title'])) {
            $title = trim((string) $requested['seo_title']);
            $seo['seo_title'] = $title;
            $seo['meta_title'] = $title;
            $fields['seo_title'] = $title;
            $fields['meta_title'] = $title;
        }
        if (isset($requested['seo_description'])) {
            $description = trim((string) $requested['seo_description']);
            $seo['seo_description'] = $description;
            $seo['meta_description'] = $description;
            $fields['seo_description'] = $description;
            $fields['meta_description'] = $description;
        }
        if ($fields !== []) {
            $seo['campaign_seo'] = array_replace((array) ($seo['campaign_seo'] ?? []), [
                'fields' => $fields,
            ]);
        }

        return $seo;
    }

    /** The web address ending a reviewer asked for, made safe and at most 75 characters. */
    private function normalizeSlugCorrection(mixed $value): string
    {
        $slug = is_string($value) ? Str::slug(trim($value)) : '';
        if ($slug === '' || mb_strlen($slug) > 75) {
            throw new InvalidArgumentException('slug must resolve to 1–75 URL-safe characters.');
        }

        return $slug;
    }
}
