<?php

namespace Klxm\Routes\Backend;

use Redaxo\Core\Content\Article;
use Redaxo\Core\Form\Widget\ArticleInput;
use Redaxo\Core\Form\Widget\Input;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Html;
use Redaxo\Core\View\HtmlAttributes;

/**
 * Link field of the backend with a switch „Page | Address“: the article picker of the core (linkmap) or a free input
 * (`/path`, `https://…`, `redaxo://12@2#anchor`). One value is submitted under `$name`: `redaxo://ID` or the address.
 *
 * Without JavaScript only the free input shows (it takes `redaxo://ID` too). assets/backend.js shows the switch, picks
 * the position from the value and writes the picked page as `redaxo://ID` into the free input – the article picker
 * itself submits nothing (no name). The one place to switch to combinable pick buttons of the core later.
 *
 * @internal
 */
final class LinkInput
{
    public static function render(string $name, string $id, string $value, ?int $languageId = null, string $placeholder = '', bool $disabled = false): Html
    {
        $page = 1 === preg_match('~^redaxo://(\d+)$~', trim($value), $m) ? Article::get((int) $m[1], $languageId) : null;
        $mode = null !== $page || '' === trim($value) ? 'page' : 'url';
        $switch = static fn (string $key, string $label): string => '<button ' . new HtmlAttributes([
            'type' => 'button',
            'class' => ['rex-button'],
            'data-routes-link-mode' => $key,
            'aria-pressed' => $key === $mode ? 'true' : 'false',
            'disabled' => $disabled,
        ])->toString() . '>' . I18n::msg($label) . '</button>';

        return Html::raw('<div ' . new HtmlAttributes(['data-routes-link' => $mode])->toString() . '>'
            . '<p data-routes-link-switch hidden><span class="rex-button-group" data-size="sm" role="group" aria-label="' . I18n::msg('routes_link_kind') . '">'
            . $switch('page', 'routes_link_page') . $switch('url', 'routes_link_address') . '</span></p>'
            . '<div data-routes-link-pane="page" hidden>'
            . new ArticleInput('', $id . '-page', $page?->id, $page?->categoryId, $disabled)->render()
            . '</div>'
            . '<div data-routes-link-pane="url">'
            . new Input($name, $value, $id, disabled: $disabled, attributes: new HtmlAttributes([
                'placeholder' => '' !== $placeholder ? $placeholder : null,
                'spellcheck' => 'false',
            ]))->render()
            . '</div></div>');
    }
}
