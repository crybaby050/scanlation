<?php

namespace App\Services\Import\Url;

use App\Services\Net\SafeHttpClient;
use App\Services\Net\UrlGuard;
use DomainException;
use Symfony\Component\DomCrawler\Crawler;

final class HtmlSelectorExtractor implements ChapterExtractor
{
    public function __construct(
        private SafeHttpClient $http,
        private UrlGuard $guard,
    ) {
    }

    public function strategy(): string
    {
        return 'html_selector';
    }

    public function extract(
        string $chapterUrl,
        array $profile
    ): ChapterManifest {
        $hosts = $profile['allowed_hosts'] ?? [];
        $settings = config('scanlation.url_import');

        if (! is_array($hosts) || $hosts === []) {
            throw new DomainException('Liste des domaines autorisés absente.');
        }

        $response = $this->http->get(
            $chapterUrl,
            $hosts,
            (int) $settings['max_html_bytes'],
            ['text/html'],
        );

        $finalUrl = $response->url;

        $crawler = new Crawler($response->body, $finalUrl);

        $selectors = $profile['extraction']['selectors'] ?? [];

        if (! is_array($selectors) || $selectors === []) {
            throw new DomainException('Sélecteurs HTML absents.');
        }

        $images = [];
        $seen = [];

        foreach ($selectors as $selector) {
            if (! is_string($selector) || trim($selector) === '') {
                continue;
            }

            $crawler->filter($selector)->each(
                function (Crawler $node) use (
                    &$images,
                    &$seen,
                    $hosts,
                    $finalUrl,
                    $profile
                ): void {
                    $attributes = $profile['extraction']['attributes']
                        ?? ['data-src', 'data-lazy-src', 'src'];

                    $url = null;

                    foreach ($attributes as $attribute) {
                        $value = trim($node->attr($attribute) ?? '');

                        if ($value !== '') {
                            $url = $value;
                            break;
                        }
                    }

                    if ($url === null) {
                        return;
                    }

                    $absoluteUrl = $this->resolveUrl($url, $finalUrl);

                    $target = $this->guard->validate(
                        $absoluteUrl,
                        $hosts
                    );

                    $normalizedUrl = $target->url();

                    if (isset($seen[$normalizedUrl])) {
                        return;
                    }

                    $seen[$normalizedUrl] = true;

                    $path = parse_url($normalizedUrl, PHP_URL_PATH);
                    $name = basename($path ?: 'image');

                    $images[] = new ManifestImage(
                        $normalizedUrl,
                        $name
                    );
                }
            );

            if ($images !== []) {
                break;
            }
        }

        if ($images === []) {
            throw new DomainException(
                'Aucune image de chapitre exploitable trouvée.'
            );
        }

        $title = $crawler->filter('h1')->count() > 0
            ? trim($crawler->filter('h1')->first()->text(''))
            : null;

        return new ChapterManifest(
            $profile['key'],
            $finalUrl,
            $title !== '' ? $title : null,
            $images,
        );
    }

    private function resolveUrl(string $url, string $base): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        if (str_starts_with($url, '//')) {
            $scheme = parse_url($base, PHP_URL_SCHEME);

            return $scheme.':'.$url;
        }

        $parts = parse_url($base);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            throw new DomainException('URL de base invalide.');
        }

        $origin = $parts['scheme'].'://'.$parts['host'];

        if (str_starts_with($url, '/')) {
            return $origin.$url;
        }

        $path = $parts['path'] ?? '/';
        $directory = substr($path, 0, strrpos($path, '/') + 1);

        return $origin.$directory.$url;
    }
}