<?php

namespace Klxm\Routes;

use Redaxo\Core\Database\Column;
use Redaxo\Core\Database\Index;
use Redaxo\Core\Database\Table;

/**
 * Tables of routes – created in install() (idempotent, runs on every `console migrate`).
 */
final class Schema
{
    public const array TABLES = [Sites::TABLE, Sites::DOMAIN_TABLE, Routes::TABLE, Routes::ENTRY_TABLE, Pages::TABLE, Redirects::TABLE, Redirects::TABLE_404, IndexNow::TABLE, ProfileSource::TABLE, Sso::TOKEN_TABLE, Sso::SESSION_TABLE];

    public static function install(): void
    {
        Table::get(Sites::TABLE)
            ->ensureColumn(new Column('key', 'varchar(64)'))
            ->ensureColumn(new Column('name', 'varchar(191)'))
            ->ensureColumn(new Column('root_id', 'int(10) unsigned', false, '0'))
            ->ensureColumn(new Column('single', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('mirror', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('notfound_id', 'int(10) unsigned', true))
            ->ensureColumn(new Column('languages', 'varchar(255)', false, ''))
            ->ensureColumn(new Column('settings', 'mediumtext', true))
            ->ensureColumn(new Column('prio', 'int(10)', false, '0'))
            ->setPrimaryKey(['key'])
            ->ensure();
        Table::get(Sites::DOMAIN_TABLE)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('host', 'varchar(191)'))
            ->ensureColumn(new Column('site', 'varchar(64)', false, Site::MAIN))
            ->ensureColumn(new Column('role', 'varchar(10)', false, 'primary'))
            ->ensureColumn(new Column('language_id', 'int(10) unsigned', true))
            ->ensureColumn(new Column('https', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('note', 'varchar(191)', true))
            ->ensureIndex(new Index('host', ['host'], Index::UNIQUE))
            ->ensure();
        Table::get(Routes::TABLE)
            ->ensureColumn(new Column('article_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('language_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('site', 'varchar(64)', false, Site::MAIN))
            ->ensureColumn(new Column('slug', 'varchar(191)'))
            ->ensureColumn(new Column('path', 'varchar(500)'))
            ->ensureColumn(new Column('own_path', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('hide', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('forward_id', 'int(10) unsigned', true))
            ->setPrimaryKey(['article_id', 'language_id'])
            ->ensureIndex(new Index('site_path', ['site', 'language_id', 'path']))
            ->ensure();
        Table::get(Routes::ENTRY_TABLE)
            ->ensureColumn(new Column('source', 'varchar(64)'))
            ->ensureColumn(new Column('entity', 'varchar(191)'))
            ->ensureColumn(new Column('language_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('site', 'varchar(64)', false, Site::MAIN))
            ->ensureColumn(new Column('article_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('slug', 'varchar(191)'))
            ->ensureColumn(new Column('path', 'varchar(500)'))
            ->ensureColumn(new Column('params', 'text', true))
            ->ensureColumn(new Column('modified', 'int(10) unsigned', true))
            ->ensureColumn(new Column('sitemap', 'tinyint(1)', false, '1'))
            ->ensureColumn(new Column('images', 'text', true))
            ->ensureColumn(new Column('valid_from', 'int(10) unsigned', true))
            ->ensureColumn(new Column('valid_until', 'int(10) unsigned', true))
            ->ensureColumn(new Column('noindex', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('canonical', 'varchar(500)', false, ''))
            ->setPrimaryKey(['source', 'entity', 'language_id'])
            ->ensureIndex(new Index('site_path', ['site', 'language_id', 'path']))
            ->ensure();
        Table::get(Pages::TABLE)
            ->ensureColumn(new Column('article_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('language_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('title', 'varchar(191)', false, ''))
            ->ensureColumn(new Column('description', 'text', true))
            ->ensureColumn(new Column('image', 'varchar(191)', false, ''))
            ->ensureColumn(new Column('noindex', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('nofollow', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('canonical', 'varchar(500)', false, ''))
            ->ensureColumn(new Column('redirect', 'varchar(500)', false, ''))
            ->ensureColumn(new Column('redirect_code', 'smallint(3)', false, '301'))
            ->ensureColumn(new Column('sitemap', 'tinyint(1)', false, '1'))
            ->ensureColumn(new Column('type', 'varchar(40)', false, 'WebPage'))
            ->ensureColumn(new Column('updated', 'datetime', true))
            ->setPrimaryKey(['article_id', 'language_id'])
            ->ensure();
        Table::get(Redirects::TABLE)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('site', 'varchar(64)', false, ''))
            ->ensureColumn(new Column('source', 'varchar(500)'))
            ->ensureColumn(new Column('source_hash', 'varchar(40)'))
            ->ensureColumn(new Column('wildcard', 'tinyint(1)', false, '0'))
            ->ensureColumn(new Column('target', 'varchar(500)'))
            ->ensureColumn(new Column('code', 'smallint(3)', false, '301'))
            ->ensureColumn(new Column('keep_query', 'tinyint(1)', false, '1'))
            ->ensureColumn(new Column('note', 'varchar(191)', true))
            ->ensureColumn(new Column('origin', 'varchar(10)', false, 'manual'))
            ->ensureColumn(new Column('hits', 'int(10) unsigned', false, '0'))
            ->ensureColumn(new Column('last_hit', 'datetime', true))
            ->ensureColumn(new Column('active', 'tinyint(1)', false, '1'))
            ->ensureColumn(new Column('expires', 'datetime', true))
            ->ensureColumn(new Column('created', 'datetime', true))
            ->ensureColumn(new Column('updated', 'datetime', true))
            ->ensureIndex(new Index('source_hash', ['source_hash']))
            ->ensure();
        Table::get(Redirects::TABLE_404)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('site', 'varchar(64)', false, Site::MAIN))
            ->ensureColumn(new Column('path', 'varchar(500)'))
            ->ensureColumn(new Column('path_hash', 'varchar(40)'))
            ->ensureColumn(new Column('hits', 'int(10) unsigned', false, '1'))
            ->ensureColumn(new Column('first_seen', 'datetime', true))
            ->ensureColumn(new Column('last_seen', 'datetime', true))
            ->ensureIndex(new Index('path_hash', ['path_hash']))
            ->ensure();
        Table::get(IndexNow::TABLE)
            ->ensureColumn(new Column('url', 'varchar(500)'))
            ->ensureColumn(new Column('url_hash', 'varchar(40)'))
            ->ensureColumn(new Column('host', 'varchar(191)'))
            ->ensureColumn(new Column('queued', 'datetime'))
            ->setPrimaryKey(['url_hash'])
            ->ensure();
        Table::get(ProfileSource::TABLE)
            ->ensureColumn(new Column('key', 'varchar(64)'))
            ->ensureColumn(new Column('label', 'varchar(191)'))
            ->ensureColumn(new Column('config', 'mediumtext'))
            ->ensureColumn(new Column('active', 'tinyint(1)', false, '1'))
            ->ensureColumn(new Column('prio', 'int(10)', false, '0'))
            ->setPrimaryKey(['key'])
            ->ensure();
        Table::get(Sso::TOKEN_TABLE)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('token_hash', 'char(64)'))
            ->ensureColumn(new Column('user_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('host', 'varchar(191)'))
            ->ensureColumn(new Column('next_url', 'text'))
            ->ensureColumn(new Column('group_key', 'char(32)'))
            ->ensureColumn(new Column('created', 'datetime'))
            ->ensureColumn(new Column('expires', 'datetime'))
            ->ensureColumn(new Column('used', 'datetime', true))
            ->ensureIndex(new Index('token_hash', ['token_hash'], Index::UNIQUE))
            ->ensureIndex(new Index('expires', ['expires']))
            ->ensure();
        Table::get(Sso::SESSION_TABLE)
            ->ensureColumn(new Column('session_id', 'varchar(255)'))
            ->ensureColumn(new Column('group_key', 'char(32)'))
            ->ensureColumn(new Column('user_id', 'int(10) unsigned'))
            ->ensureColumn(new Column('host', 'varchar(191)'))
            ->ensureColumn(new Column('created', 'datetime'))
            ->setPrimaryKey(['session_id'])
            ->ensureIndex(new Index('group_key', ['group_key']))
            ->ensure();
        Routes::rebuild(true);
    }
}
