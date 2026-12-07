<?php

use App\Actions\Templates\RestoreTemplateVersion;
use App\Actions\Templates\SaveTemplate;
use App\Exceptions\TemplateRenderException;
use App\Models\Template;
use App\Models\User;

it('creates a version on each body change', function () {
    $template = Template::factory()->create(['body' => '<p>v1</p>']);

    app(SaveTemplate::class)->handle($template, ['name' => $template->name, 'subject' => null, 'body' => '<p>v2</p>', 'is_active' => true]);

    expect($template->fresh()->version)->toBe(2)
        ->and($template->versions()->pluck('body')->all())->toBe(['<p>v1</p>', '<p>v2</p>']);
});

it('does not create a version if only the name changes', function () {
    $template = Template::factory()->create();

    app(SaveTemplate::class)->handle($template, ['name' => 'Autre nom', 'subject' => $template->subject, 'body' => $template->body, 'is_active' => true]);

    expect($template->fresh()->version)->toBe(1)
        ->and($template->fresh()->name)->toBe('Autre nom');
});

it('restores an old version as a new version', function () {
    $template = Template::factory()->create(['body' => '<p>v1</p>']);
    app(SaveTemplate::class)->handle($template, ['name' => $template->name, 'subject' => null, 'body' => '<p>v2</p>', 'is_active' => true]);
    $first = $template->versions()->where('version', 1)->firstOrFail();

    app(RestoreTemplateVersion::class)->handle($template->fresh(), $first);

    expect($template->fresh()->body)->toBe('<p>v1</p>')
        ->and($template->fresh()->version)->toBe(3)
        ->and($template->versions()->count())->toBe(3);
});

it('refuses to save a body that does not compile', function () {
    $template = Template::factory()->create();

    expect(fn () => app(SaveTemplate::class)->handle($template, ['name' => 'x', 'subject' => null, 'body' => '{% if %}', 'is_active' => true]))
        ->toThrow(TemplateRenderException::class);

    expect($template->fresh()->version)->toBe(1);
});

it('creates a new template with its version 1', function () {
    $template = app(SaveTemplate::class)->handle(new Template, [
        'key' => 'nouveau', 'type' => 'document', 'name' => 'Nouveau', 'subject' => null, 'body' => '<p>Bonjour</p>', 'is_active' => true,
    ]);

    expect($template->exists)->toBeTrue()
        ->and($template->version)->toBe(1)
        ->and($template->versions()->count())->toBe(1);
});

it('renders the body and subject from the variables', function () {
    $template = Template::factory()->create([
        'subject' => 'Devis {{ devis.numero }}',
        'body' => '<p>Total : {{ devis.total }} {% if devis.numero &gt; "A" %}ok{% endif %}</p>',
    ]);
    $context = ['devis' => ['numero' => 'DEV-2026-001', 'total' => '10 DA']];

    expect($template->render($context))->toBe('<p>Total : 10 DA ok</p>')
        ->and($template->renderSubject($context))->toBe('Devis DEV-2026-001');
});

it('closes templates to the accountant', function () {
    $accountant = User::factory()->accountant()->create();

    expect($accountant->can('create', Template::class))->toBeFalse()
        ->and($accountant->can('viewAny', Template::class))->toBeFalse();
});
