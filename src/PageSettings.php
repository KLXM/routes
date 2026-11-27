<?php

namespace Klxm\Routes;

use function in_array;
use function mb_substr;
use function trim;

/**
 * SEO settings of a page in one language ({@see Pages}).
 */
final readonly class PageSettings
{
    /** Page types for schema.org (WebPage and its subtypes) */
    public const array TYPES = ['WebPage', 'AboutPage', 'ContactPage', 'FAQPage', 'CollectionPage', 'ItemPage', 'ProfilePage', 'SearchResultsPage', 'CheckoutPage', 'QAPage'];

    /** Codes of a page as redirect */
    public const array REDIRECT_CODES = [301, 302, 307, 308];

    /**
     * @param string $title own title (search results, browser tab) – replaces the title template
     * @param string $image preview image (media pool file)
     * @param string $canonical canonical address if not the page itself: link scheme (redaxo://12), path or https address
     * @param string $redirect the page leads here (link scheme, path or address) – visitors only, editors see the page
     * @param bool $sitemap listed in the sitemap.xml (and llms.txt)
     * @param string $type schema.org page type
     */
    public function __construct(
        public string $title = '',
        public string $description = '',
        public string $image = '',
        public bool $noindex = false,
        public bool $nofollow = false,
        public string $canonical = '',
        public string $redirect = '',
        public int $redirectCode = 301,
        public bool $sitemap = true,
        public string $type = 'WebPage',
    ) {}

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        $str = static fn (string $k, int $max): string => mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);
        $code = (int) ($a['redirectCode'] ?? $a['redirect_code'] ?? 301);
        $type = (string) ($a['type'] ?? 'WebPage');
        $canonical = $str('canonical', 500);
        $redirect = $str('redirect', 500);

        return new self(
            title: $str('title', 191),
            description: $str('description', 400),
            image: $str('image', 191),
            noindex: (bool) ($a['noindex'] ?? false),
            nofollow: (bool) ($a['nofollow'] ?? false),
            canonical: '' === $canonical || LinkSchemes::valid($canonical) ? $canonical : '',
            redirect: '' === $redirect || LinkSchemes::valid($redirect) ? $redirect : '',
            redirectCode: in_array($code, self::REDIRECT_CODES, true) ? $code : 301,
            sitemap: (bool) ($a['sitemap'] ?? true),
            type: in_array($type, self::TYPES, true) ? $type : 'WebPage',
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['title' => $this->title, 'description' => $this->description, 'image' => $this->image, 'noindex' => $this->noindex,
            'nofollow' => $this->nofollow, 'canonical' => $this->canonical, 'redirect' => $this->redirect,
            'redirectCode' => $this->redirectCode, 'sitemap' => $this->sitemap, 'type' => $this->type];
    }
}
