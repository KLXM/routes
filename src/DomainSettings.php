<?php

namespace Klxm\Routes;

use Redaxo\Core\Form\Field\Checkbox;
use Redaxo\Core\Form\Field\Choice;
use Redaxo\Core\Form\Field\Text;
use Redaxo\Core\Form\Field\Textarea;
use Redaxo\Core\Translation\Translatable;

/**
 * Settings of routes for a domain of yrewrite – in the backend, or fixed in code ({@see Attribute\AsRoutesDomain}).
 */
final class DomainSettings
{
    #[Choice(new Translatable('routes_ai'), choices: [
        'allow' => new Translatable('routes_ai_allow'),
        'training' => new Translatable('routes_ai_training'),
        'all' => new Translatable('routes_ai_all'),
    ], note: new Translatable('routes_ai_note'))]
    public string $ai = 'allow';

    #[Checkbox(new Translatable('routes_llms'))]
    public bool $llms = true;

    #[Checkbox(new Translatable('routes_llms_full'))]
    public bool $llmsFull = false;

    #[Textarea(new Translatable('routes_llms_description'), rows: 2)]
    public string $description = '';

    #[Checkbox(new Translatable('routes_markdown'))]
    public bool $markdown = true;

    #[Checkbox(new Translatable('routes_previews'), note: new Translatable('routes_previews_note'))]
    public bool $previews = false;

    #[Checkbox(new Translatable('routes_indexnow'), note: new Translatable('routes_indexnow_note'))]
    public bool $indexNow = false;

    #[Text(new Translatable('routes_indexnow_key'), note: new Translatable('routes_indexnow_key_note'), maxLength: 128)]
    public string $indexNowKey = '';

    #[Checkbox(new Translatable('routes_sso'), note: new Translatable('routes_sso_note'))]
    public bool $sso = false;

    public function crawlers(): AiCrawlers
    {
        return AiCrawlers::tryFrom($this->ai) ?? AiCrawlers::Allow;
    }
}
