<?php

declare(strict_types=1);

namespace App\Service;

interface ContentNormalizerInterface
{
    /**
     * Sanitize HTML content.
     *
     * @param string $content
     *   The HTML string
     *
     * @return string
     *   Sanitize HTML
     */
    public function sanitize(string $content): string;

    /**
     * Convert plain-text newlines to <br> tags.
     *
     * @param string $content
     *   Plain-text content
     *
     * @return string
     *   Content with newlines converted to <br>
     */
    public function newlinesToHtml(string $content): string;

    /**
     * Trim content length.
     */
    public function trimLength(string $content, int $maxLength, bool $onWords = true): string;

    public function getTextFromHtml(string $htmlContent): string;

    /**
     * Make plain-text excerpt from HTML content.
     *
     * Removes all tags, decodes entities, puts one space between block elements, collapses whitespace and trims the
     * text on whole words to Event::EXCERPT_MAX_LENGTH.
     *
     * @param string $htmlContent
     *   The HTML string
     *
     * @return string
     *   The plain-text excerpt
     */
    public function htmlToExcerpt(string $htmlContent): string;
}
