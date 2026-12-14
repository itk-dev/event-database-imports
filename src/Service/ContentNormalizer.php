<?php

namespace App\Service;

use App\Entity\Event;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\String\UnicodeString;

final readonly class ContentNormalizer implements ContentNormalizerInterface
{
    public function __construct(
        private HtmlSanitizerInterface $feedHtmlSanitizer,
    ) {
    }

    public function sanitize(string $content): string
    {
        return $this->feedHtmlSanitizer->sanitize($content);
    }

    public function newlinesToHtml(string $content): string
    {
        return nl2br($content, false);
    }

    public function trimLength(string $content, int $maxLength, bool $onWords = true): string
    {
        $str = new UnicodeString($content);

        return $onWords ? $this->wordSplitter($str, $maxLength) : $str->trim()->truncate($maxLength)->toString();
    }

    public function getTextFromHtml(string $htmlContent): string
    {
        $crawler = new Crawler($htmlContent);

        return $crawler->filterXPath('//text()')->text();
    }

    public function htmlToExcerpt(string $htmlContent): string
    {
        // Put a space at block elements, so text from two paragraphs does not join.
        $text = preg_replace('#</?(?:p|div|br|li|ul|ol|h[1-6]|blockquote|table|tr|td|th|section|article|header|footer|pre|hr|dl|dt|dd)\b[^>]*>#i', ' ', $htmlContent) ?? $htmlContent;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text);

        return $this->trimLength($text, Event::EXCERPT_MAX_LENGTH);
    }

    /**
     * Trim content length on whole words.
     *
     * @param UnicodeString $str
     *   The content to trim in length
     * @param int $maxLength
     *   The max length of content to return
     *
     * @return string
     *   The trimmed content wit max length
     */
    private function wordSplitter(UnicodeString $str, int $maxLength): string
    {
        $str = $str->truncate($maxLength, '', false)->trim();

        if ($str->length() > $maxLength) {
            // The truncate function above has returned a string longer then max length. Remove the last space character
            // and any non-space characters from end of string.
            $str = new UnicodeString(preg_replace('/\s+\S+$/u', '', $str->toString()));
            // Truncate the string hard if the string is still longer than the max length, e.g. if it's a single very
            // long word.
            if ($str->length() > $maxLength) {
                $str = $str->truncate($maxLength);
            }
        }

        return $str->toString();
    }
}
