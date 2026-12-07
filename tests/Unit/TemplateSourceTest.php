<?php

use App\Templates\TemplateSource;

it('decodes entities only inside Twig tags', function () {
    $body = '<p>a &gt; b {% if n &gt; 1 and s == &quot;x&quot; %}ok{% endif %} &amp; fin</p>';

    expect(TemplateSource::normalize($body))
        ->toBe('<p>a &gt; b {% if n > 1 and s == "x" %}ok{% endif %} &amp; fin</p>');
});

it('converts HTML to plain text for an email', function () {
    $html = "<p>Bonjour A&amp;B,</p>\n<p>Ligne 1<br>Ligne 2</p>\n<ul><li>un</li><li>deux</li></ul>";

    expect(TemplateSource::toPlainText($html))->toBe("Bonjour A&B,\n\nLigne 1\nLigne 2\n\nun\ndeux");
});

it('forbids dompdf from loading remote resources', function () {
    expect(config('dompdf.options.enable_remote'))->toBeFalse();
});

it('removes HTML tags outside the allowlist', function () {
    $html = '<p onclick="x()">a</p><script>alert(1)</script><img src="http://x/y.png"><strong>b</strong>';

    expect(TemplateSource::sanitizeHtml($html))->toBe('<p>a</p>alert(1)<strong>b</strong>');
});
