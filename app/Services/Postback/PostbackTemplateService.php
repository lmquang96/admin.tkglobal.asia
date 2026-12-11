<?php

namespace App\Services\Postback;

use InvalidArgumentException;

class PostbackTemplateService
{
    public function getSupportedMacros(): array
    {
        return config('postback.macros', []);
    }

    public function extractMacros(string $template): array
    {
        preg_match_all(
            '/\{([a-zA-Z0-9_]+)\}/',
            $template,
            $matches
        );

        return array_values(
            array_unique($matches[1] ?? [])
        );
    }

    public function validateTemplate(string $template): void
    {
        $macros = $this->extractMacros($template);

        $supported = array_keys(
            $this->getSupportedMacros()
        );

        $invalid = array_diff($macros, $supported);

        if (!empty($invalid)) {
            throw new InvalidArgumentException(
                'Unsupported macros: ' .
                    implode(', ', $invalid)
            );
        }
    }

    public function validateUrlTemplate(string $url): void
    {
        $this->validateTemplate($url);

        $parts = parse_url($url);

        if (
            $parts === false ||
            empty($parts['host']) ||
            !in_array(
                strtolower($parts['scheme'] ?? ''),
                ['http', 'https'],
                true
            )
        ) {
            throw new InvalidArgumentException(
                'Invalid postback URL.'
            );
        }

        foreach (['scheme', 'host', 'port'] as $part) {
            if (!empty($this->extractMacros(
                (string) ($parts[$part] ?? '')
            ))) {
                throw new InvalidArgumentException(
                    'Macros are not allowed in URL authority.'
                );
            }
        }

        if (
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['fragment'])
        ) {
            throw new InvalidArgumentException(
                'URL credentials and fragments are not allowed.'
            );
        }
    }
}
