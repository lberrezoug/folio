<?php

namespace App\Templates;

use App\Exceptions\TemplateRenderException;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityPolicy;
use Twig\Source;
use Twig\Token;

/**
 * Single entry point of Twig in the application. Minimal whitelist:
 * three tags, ten filters, no function, no method, no
 * object property. The context is checked: arrays and strings only.
 */
final class TemplateRenderer
{
    public const TAGS = ['if', 'for', 'set'];

    public const FILTERS = ['escape', 'e', 'upper', 'lower', 'capitalize', 'default', 'nl2br', 'length', 'join', 'trim'];

    /**
     * @param  array<string, mixed>  $context
     */
    public function render(string $source, array $context, bool $html = true): string
    {
        self::assertPlain($context);

        $twig = new Environment(new ArrayLoader(['modele' => $source]), [
            'autoescape' => $html ? 'html' : false,
            'strict_variables' => true,
            'cache' => false,
        ]);
        $twig->addExtension(new SandboxExtension(
            new SecurityPolicy(self::TAGS, self::FILTERS, [], [], []),
            true,
        ));

        try {
            self::assertNoDynamicAttribute($twig, $source);

            return $twig->render('modele', $context);
        } catch (Error $e) {
            throw TemplateRenderException::forTwig($e);
        }
    }

    /**
     * Twig compiles attribute() as a property access: the function
     * whitelist does not see it. It is rejected on the tokens.
     */
    private static function assertNoDynamicAttribute(Environment $twig, string $source): void
    {
        $stream = $twig->tokenize(new Source($source, 'modele'));

        while (! $stream->isEOF()) {
            $token = $stream->getCurrent();

            if ($token->test(Token::NAME_TYPE, 'attribute') && $stream->look()->getValue() === '(') {
                throw new SecurityError('La fonction « attribute » est interdite.', $token->getLine(), new Source($source, 'modele'));
            }

            $stream->next();
        }
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function assertPlain(array $values, string $path = ''): void
    {
        foreach ($values as $key => $value) {
            $here = $path === '' ? (string) $key : "{$path}.{$key}";

            if (is_array($value)) {
                self::assertPlain($value, $here);
            } elseif (! is_scalar($value) && $value !== null) {
                throw TemplateRenderException::plainContextRequired($here);
            }
        }
    }
}
