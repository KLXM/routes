<?php

namespace Klxm\Routes;

use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ExtensionPoint\ArticleContentUpdated;
use Redaxo\Core\Content\ExtensionPoint\ArticleStatusChanged;
use Redaxo\Core\Content\ExtensionPoint\ArticleUpdated;
use Redaxo\Core\Cronjob\AsCronjob;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\ExtensionPoint\AsExtension;
use Redaxo\Core\Language\Language;
use Symfony\Component\HttpClient\HttpClient;
use Throwable;

use function array_chunk;
use function bin2hex;
use function count;
use function parse_url;
use function random_bytes;
use function sha1;
use function strtolower;

use const PHP_URL_HOST;

/**
 * IndexNow (indexnow.org): changed addresses are reported to Bing, Yandex, Seznam, Naver & co. – they then crawl them
 * soon (Bing also feeds the search of ChatGPT and Copilot). Google doesn't take part.
 *
 * Opt-in per website (setting „IndexNow“): changed pages are queued (table rex_routes_indexnow) and reported in
 * bundles by the cronjob `routes_indexnow` (every 10 minutes) or `console routes:indexnow`. The key file /{key}.txt is
 * answered by the router. Only primary domains, never locked websites or local hosts.
 */
final class IndexNow
{
    public const string TABLE = 'rex_routes_indexnow';
    public const string ENDPOINT = 'https://api.indexnow.org/indexnow';

    /** New key for the settings */
    public static function newKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    /** Queue an address if its website reports to IndexNow */
    public static function queue(string $url): void
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $domain = '' !== $host ? Sites::forHost($host) : null;
        $site = null !== $domain ? Sites::get($domain->site) : null;
        if (null === $site || DomainRole::Primary !== $domain->role || !$site->settings->indexNow || '' === $site->settings->indexNowKey
            || Robots::locked($site, $domain) || Sites::isLocal($host)) {
            return;
        }
        try {
            Sql::factory()->setQuery('INSERT IGNORE INTO ' . self::TABLE . ' (url, url_hash, host, queued) VALUES (?, ?, ?, NOW())', [$url, sha1($url), $host]);
        } catch (Throwable) {
            // reporting is never more important than saving
        }
    }

    /** Queue all language versions of a page */
    public static function queuePage(int $articleId): void
    {
        foreach (Language::getAll() as $l) {
            $a = Article::get($articleId, $l->id);
            if ($a && $a->isOnline() && !Pages::hidden($articleId, $l->id) && '' !== ($url = Router::canonical($articleId, $l->id))) {
                self::queue($url);
            }
        }
    }

    /** @internal */
    #[AsExtension(ArticleContentUpdated::class)]
    #[AsExtension(ArticleUpdated::class)]
    #[AsExtension(ArticleStatusChanged::class)]
    public static function changed(ArticleContentUpdated|ArticleUpdated|ArticleStatusChanged $ep): void
    {
        self::queuePage($ep->article->id);
    }

    /**
     * Report the queue; returns the number of reported addresses.
     *
     * @internal
     */
    #[AsCronjob('routes_indexnow', '*/10 * * * *')]
    public static function flush(): string
    {
        $rows = Sql::factory()->getArray('SELECT url, url_hash, host FROM ' . self::TABLE . ' ORDER BY queued LIMIT 10000');
        $byHost = [];
        foreach ($rows as $r) {
            $byHost[(string) $r['host']][] = $r;
        }
        $sent = 0;
        $errors = [];
        foreach ($byHost as $host => $list) {
            $domain = Sites::forHost($host);
            $site = null !== $domain ? Sites::get($domain->site) : null;
            $key = $site?->settings->indexNowKey ?? '';
            foreach (array_chunk($list, 10000) as $chunk) {
                $hashes = [];
                $urls = [];
                foreach ($chunk as $r) {
                    $urls[] = (string) $r['url'];
                    $hashes[] = (string) $r['url_hash'];
                }
                if ('' !== $key) {
                    try {
                        $res = HttpClient::create(['timeout' => 15])->request('POST', self::ENDPOINT, ['json' => [
                            'host' => $host, 'key' => $key, 'keyLocation' => 'https://' . $host . Router::base() . '/' . $key . '.txt', 'urlList' => $urls,
                        ]]);
                        $status = $res->getStatusCode();
                        if ($status >= 300) {
                            $errors[] = $host . ': HTTP ' . $status;
                            continue;   // keep the queue for the next run
                        }
                        $sent += count($urls);
                    } catch (Throwable $e) {
                        $errors[] = $host . ': ' . $e->getMessage();
                        continue;
                    }
                }
                Sql::factory()->setQuery('DELETE FROM ' . self::TABLE . ' WHERE url_hash IN (' . implode(',', array_fill(0, count($hashes), '?')) . ')', $hashes);
            }
        }

        return $sent . ' Adressen gemeldet' . ([] !== $errors ? ' – Fehler: ' . implode('; ', $errors) : '');
    }

    /** @internal Key file /{key}.txt (proof of ownership for IndexNow) */
    public static function keyFile(string $path): void
    {
        $key = Router::site()->settings->indexNowKey;
        if ('' !== $key && $path === '/' . $key . '.txt') {
            Router::respond($key, 'text/plain; charset=utf-8');
        }
    }
}
