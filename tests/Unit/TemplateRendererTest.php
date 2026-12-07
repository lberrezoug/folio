<?php

use App\Exceptions\TemplateRenderException;
use App\Templates\TemplateRenderer;

function render(string $source, array $context = []): string
{
    return (new TemplateRenderer)->render($source, $context);
}

it('replaces a variable and escapes HTML', function () {
    expect(render('Bonjour {{ contact.prenom }}', ['contact' => ['prenom' => '<b>Amine</b>']]))
        ->toBe('Bonjour &lt;b&gt;Amine&lt;/b&gt;');
});

it('allows if, for and set', function () {
    $out = render('{% set n = 2 %}{% if n > 1 %}{% for l in lignes %}[{{ l }}]{% endfor %}{% endif %}', ['lignes' => ['a', 'b']]);
    expect($out)->toBe('[a][b]');
});

it('allows the allowlisted filters', function () {
    expect(render('{{ x|upper }}{{ y|default("vide") }}', ['x' => 'abc', 'y' => '']))->toBe('ABCvide');
});

it('refuses a context that contains an object', function () {
    render('{{ a.b }}', ['a' => new stdClass]);
})->throws(TemplateRenderException::class, 'texte');

dataset('attacks', [
    'PHP function' => ["{{ system('id') }}"],
    'constant' => ["{{ constant('PHP_VERSION') }}"],
    'attribute' => ["{{ attribute(a, 'x') }}"],
    'include' => ["{% include 'x' %}"],
    'source' => ["{{ source('x') }}"],
    '_self' => ['{{ _self.env }}'],
    'map filter' => ["{{ ['a']|map(v => v) }}"],
    'filter filter' => ["{{ ['a']|filter(v => v) }}"],
    'reduce filter' => ["{{ ['a']|reduce((c, v) => c ~ v) }}"],
    'sort filter' => ["{{ ['a']|sort((a, b) => a <=> b) }}"],
    'raw filter' => ['{{ a|raw }}'],
    'import tag' => ["{% import 'x' as y %}"],
    'macro tag' => ['{% macro m() %}{% endmacro %}'],
    'apply tag' => ['{% apply upper %}x{% endapply %}'],
    'block function' => ["{{ block('x') }}"],
    'parent function' => ['{{ parent() }}'],
    'dump function' => ['{{ dump(a) }}'],
    'range function' => ['{% for i in range(1, 3) %}{{ i }}{% endfor %}'],
    'random function' => ['{{ random() }}'],
    'date function' => ["{{ date('now') }}"],
    'function inside a set' => ["{% set x = system('id') %}{{ x }}"],
    'function nested in an if' => ["{% if constant('PHP_VERSION') %}x{% endif %}"],
    'full context' => ['{{ _context|keys|join(",") }}'],
    'keys filter' => ['{{ a|keys|join(",") }}'],
    'format filter' => ["{{ '%s'|format(a.x) }}"],
    'replace filter' => ["{{ 'abc'|replace({'a': 'b'}) }}"],
    'slice filter' => ["{{ 'abc'|slice(1) }}"],
    'json_encode filter' => ['{{ a|json_encode }}'],
    'batch filter' => ['{{ a|batch(2)|join }}'],
    'extends tag' => ["{% extends 'x' %}"],
    'embed tag' => ["{% embed 'x' %}{% endembed %}"],
    'do tag' => ['{% do a %}'],
    'with tag' => ['{% with {x: 1} %}{{ x }}{% endwith %}'],
    'sandbox tag' => ["{% sandbox %}{% include 'x' %}{% endsandbox %}"],
    'block tag' => ['{% block b %}x{% endblock %}'],
    'use tag' => ["{% use 'x' %}"],
    'from tag' => ["{% from 'x' import y %}"],
    'flush tag' => ['{% flush %}'],
    'test callable' => ['{% if a is callable %}x{% endif %}'],
]);

it('cleanly refuses anything outside the allowlist', function (string $source) {
    render($source, ['a' => ['x' => 'y']]);
})->with('attacks')->throws(TemplateRenderException::class);

it('refuses an unknown variable with a message in French', function () {
    expect(fn () => render('{{ inconnue.valeur }}'))
        ->toThrow(TemplateRenderException::class, 'variable');
});

it('refuses a syntax error and reports the line', function () {
    expect(fn () => render("a\n{% if %}"))
        ->toThrow(TemplateRenderException::class, 'ligne 2');
});
