<?php

namespace hexa_package_article_campaigns\Contracts;

/** The saved article a correction is written for, as far as cleaning up the correction needs to know it. */
interface CorrectionTarget
{
    /** The saved article text. */
    public function body(): string;

    /** @return array<int, mixed> the saved section names */
    public function categories(): array;

    /** @return array<string, mixed> the saved search and summary fields */
    public function seoData(): array;

    /** Whether this correction is the article's first text, written by a chat. */
    public function isFirstDraft(): bool;

    /** Whether the campaign publishes without tags. */
    public function tagsDisabled(): bool;

    /**
     * The WordPress sections these names stand for in the campaign.
     *
     * @param array<int, string> $names
     * @return array<int, int>
     */
    public function eligibleCategoryIds(array $names): array;

    /**
     * Reads the declared subject and links its first mention.
     *
     * @param mixed $declared what the writer sent
     * @return array{subject: array{name: string, url: ?string}|null, html: string, linked: bool} no subject when it is not usable
     */
    public function linkSubject(mixed $declared, string $body): array;
}
