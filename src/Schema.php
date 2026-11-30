<?php

namespace Klxm\Routes;

use Redaxo\Core\Database\Column;
use Redaxo\Core\Database\Index;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Database\Table;

/**
 * Tables of routes – created in install() (idempotent, runs on every `console migrate`).
 */
final class Schema
{
    /** Tables of the rewriter until 1.0.0-beta.12 – kept, read by `fluid:import:routes` */
    public const array LEGACY = ['rex_routes_site', 'rex_routes_domain', 'rex_routes_path', 'rex_routes_entry', 'rex_routes_page', 'rex_routes_profile'];

    public const array TABLES = [Redirects::TABLE, Redirects::TABLE_404, IndexNow::TABLE, Sso::TOKEN_TABLE, Sso::SESSION_TABLE];

    public static function install(): void
    {
        Table::get(Redirects::TABLE)
            ->ensurePrimaryIdColumn()
            ->ensureColumn(new Column('site', 'varchar(191)', false, ''))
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
            ->ensureColumn(new Column('site', 'varchar(191)', false, ''))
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
        // rules of the former main website apply to all domains
        Sql::factory()->setQuery("UPDATE " . Redirects::TABLE . " SET site = '' WHERE site = 'main'");
    }
}
