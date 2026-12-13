<?php

namespace Tests\Unit;

use Tests\TestCase;

class ErrorLayoutTokenSyncTest extends TestCase
{
    public function test_error_layout_custom_properties_match_app_css_tokens(): void
    {
        $layoutCss = file_get_contents(resource_path('views/errors/layout.blade.php'));
        $appCss = file_get_contents(resource_path('css/app.css'));

        $this->assertIsString($layoutCss);
        $this->assertIsString($appCss);

        $layoutTokens = $this->parseRootCustomProperties($layoutCss);
        $appTokens = $this->parseRootCustomProperties($appCss);

        $this->assertNotEmpty($layoutTokens);
        $this->assertNotEmpty($appTokens);

        $tokenMap = [
            '--bg' => '--background',
            '--card' => '--card',
            '--fg' => '--foreground',
            '--muted-fg' => '--muted-foreground',
            '--border' => '--border',
            '--border-strong' => '--border-strong',
            '--sunken' => '--sunken',
            '--primary' => '--primary',
            '--primary-hover' => '--primary-hover',
            '--primary-fg' => '--primary-foreground',
            '--rail' => '--sidebar',
            '--ring' => '--ring',
            '--status-neutral-bg' => '--status-neutral-bg',
            '--status-neutral-border' => '--status-neutral-border',
            '--status-neutral-text' => '--status-neutral-text',
            '--status-warning-bg' => '--status-warning-bg',
            '--status-warning-border' => '--status-warning-border',
            '--status-warning-text' => '--status-warning-text',
            '--status-danger-bg' => '--status-danger-bg',
            '--status-danger-border' => '--status-danger-border',
            '--status-danger-text' => '--status-danger-text',
        ];

        $this->assertSame(
            array_keys($tokenMap),
            array_keys($layoutTokens),
            'Every custom property in resources/views/errors/layout.blade.php must be tracked against resources/css/app.css.',
        );

        foreach ($tokenMap as $layoutToken => $appToken) {
            $expected = $this->resolveTokenValue($appToken, $appTokens);
            $actual = $layoutTokens[$layoutToken];

            $this->assertSame(
                $expected,
                $actual,
                sprintf(
                    'Error layout token %s (%s) does not match app.css token %s (%s).',
                    $layoutToken,
                    $actual,
                    $appToken,
                    $expected,
                ),
            );
        }
    }

    /**
     * @return array<string, string>
     */
    private function parseRootCustomProperties(string $source): array
    {
        $matched = preg_match('/:root\s*\{([^}]*)\}/s', $source, $rootMatch);
        $this->assertSame(1, $matched, 'Expected a :root block containing CSS custom properties.');

        preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/i', $rootMatch[1], $matches, PREG_SET_ORDER);

        $tokens = [];
        foreach ($matches as $match) {
            $tokens[$match[1]] = trim((string) preg_replace('/\s+/', ' ', $match[2]));
        }

        return $tokens;
    }

    /**
     * @param  array<string, string>  $tokens
     */
    private function resolveTokenValue(string $name, array $tokens): string
    {
        $this->assertArrayHasKey($name, $tokens, sprintf('Missing token %s in resources/css/app.css.', $name));

        $value = $tokens[$name];
        $depth = 0;

        while (preg_match('/^var\((--[a-z0-9-]+)\)$/i', $value, $aliasMatch) === 1) {
            $depth++;
            $this->assertLessThan(10, $depth, sprintf('Circular token alias detected for %s.', $name));

            $alias = $aliasMatch[1];
            $this->assertArrayHasKey($alias, $tokens, sprintf('Missing aliased token %s in resources/css/app.css.', $alias));
            $value = $tokens[$alias];
        }

        return $value;
    }
}
