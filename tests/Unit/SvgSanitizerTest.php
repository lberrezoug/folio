<?php

use App\Support\Branding\SvgSanitizer;

it('keeps a simple SVG', function () {
    $clean = SvgSanitizer::clean('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect width="40" height="40" fill="#14213D"/><text x="6" y="27" fill="#fff">LB</text></svg>');

    expect($clean)->toContain('<svg')->toContain('<rect')->toContain('LB');
});

it('removes scripts, event handlers and foreign content', function (string $payload) {
    $clean = SvgSanitizer::clean('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10">'.$payload.'<rect width="10" height="10"/></svg>');

    expect($clean)->not->toBeNull()
        ->and(strtolower((string) $clean))->not->toContain('script')
        ->not->toContain('onload')
        ->not->toContain('onclick')
        ->not->toContain('foreignobject')
        ->not->toContain('javascript:')
        ->not->toContain('exemple.test');
})->with([
    'script' => ['<script>alert(1)</script>'],
    'onload' => ['<g onload="alert(1)"><circle r="2"/></g>'],
    'onclick' => ['<circle r="2" onclick="alert(1)"/>'],
    'foreignObject' => ['<foreignObject><iframe src="https://exemple.test"></iframe></foreignObject>'],
    'javascript link' => ['<a xlink:href="javascript:alert(1)"><circle r="2"/></a>'],
    'remote image' => ['<image xlink:href="https://exemple.test/pixel.png" width="1" height="1"/>'],
    'remote use' => ['<use xlink:href="https://exemple.test/sprite.svg#a"/>'],
]);

it('refuses anything that is not an SVG', function (string $content) {
    expect(SvgSanitizer::clean($content))->toBeNull();
})->with([
    'empty' => [''],
    'text' => ['bonjour'],
    'html' => ['<html><body><script>alert(1)</script></body></html>'],
    'malformed XML' => ['<svg xmlns="http://www.w3.org/2000/svg"><rect></svg'],
]);

it('refuses an oversized SVG', function () {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg">'.str_repeat('<rect width="1" height="1"/>', 40000).'</svg>';

    expect(strlen($svg))->toBeGreaterThan(SvgSanitizer::MAX_BYTES)
        ->and(SvgSanitizer::clean($svg))->toBeNull();
});
