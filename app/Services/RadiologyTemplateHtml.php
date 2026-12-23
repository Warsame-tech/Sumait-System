<?php

namespace App\Services;

class RadiologyTemplateHtml
{
    public function sanitize(string $content): string
    {
        // Legacy plain text is escaped before conversion; existing rows are never rewritten on read.
        if (!preg_match('/<\/?[a-z][^>]*>/i', $content)) {
            $content = '<p>'.nl2br(htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false).'</p>';
        }
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('Cache.DefinitionImpl', null);
        $config->set('HTML.Allowed', 'p[style],div[style],strong,b,em,i,u,h1[style],h2[style],h3[style],ul[style],ol[style],li[style],table[style|border|cellpadding|cellspacing],thead,tbody,tfoot,tr[style],th[style|colspan|rowspan|scope],td[style|colspan|rowspan],br,hr,span[style],sub,sup');
        $config->set('CSS.AllowedProperties', ['font-family', 'font-size', 'font-weight', 'font-style', 'text-decoration', 'color', 'background-color', 'text-align', 'margin-left', 'padding-left', 'line-height', 'width', 'border', 'border-collapse', 'padding', 'vertical-align']);
        $config->set('CSS.AllowedFonts', ['Arial', 'Helvetica', 'Times New Roman', 'Georgia', 'sans-serif', 'serif']);
        $config->set('CSS.AllowTricky', false);
        $config->set('URI.DisableExternalResources', true);
        $config->set('URI.DisableResources', true);
        $config->set('HTML.ForbiddenElements', ['script', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'svg', 'math', 'style', 'link', 'meta']);
        return (new \HTMLPurifier($config))->purify($content);
    }

    public function meaningful(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return preg_match('/[^\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]/u', $text) === 1;
    }
}
