<?php

namespace App\Services\Postback;

use App\Models\Conversion;
use App\Models\PostbackConfig;
use App\Enums\Postback\PostbackEvent;
use App\Enums\Postback\PostbackMethod;
use InvalidArgumentException;
use App\Services\Postback\PostbackTemplateService;

class PostbackMacroService
{
    public function __construct(
        protected PostbackTemplateService $templateService
    ) {}

    // public function getSupportedMacros(): array
    // {
    //     return config('postback.macros', []);
    // }

    // public function extractMacros(string $template): array
    // {
    //     preg_match_all(
    //         '/\{([a-zA-Z0-9_]+)\}/',
    //         $template,
    //         $matches
    //     );

    //     return array_values(
    //         array_unique($matches[1] ?? [])
    //     );
    // }

    // public function validateTemplate(string $template): void
    // {
    //     $macros = $this->extractMacros($template);

    //     $supported = array_keys(
    //         $this->getSupportedMacros()
    //     );

    //     $invalid = array_diff($macros, $supported);

    //     if (!empty($invalid)) {
    //         throw new InvalidArgumentException(
    //             'Unsupported macros: ' .
    //             implode(', ', $invalid)
    //         );
    //     }
    // }

    public function renderString(
        string $template,
        array $data,
        bool $urlEncode = false
    ): string {
        $this->templateService->validateTemplate($template);

        return preg_replace_callback(
            '/\{([a-zA-Z0-9_]+)\}/',
            function ($matches) use ($data, $urlEncode) {
                $key = $matches[1];

                if (!array_key_exists($key, $data)) {
                    throw new InvalidArgumentException(
                        "Missing macro data: {$key}"
                    );
                }

                $value = (string) ($data[$key] ?? '');

                return $urlEncode
                    ? rawurlencode($value)
                    : $value;
            },
            $template
        );
    }

    // public function validateUrlTemplate(string $url): void
    // {
    //     $this->validateTemplate($url);

    //     $parts = parse_url($url);

    //     if (
    //         $parts === false ||
    //         empty($parts['host']) ||
    //         !in_array(
    //             strtolower($parts['scheme'] ?? ''),
    //             ['http', 'https'],
    //             true
    //         )
    //     ) {
    //         throw new InvalidArgumentException(
    //             'Invalid postback URL.'
    //         );
    //     }

    //     foreach (['scheme', 'host', 'port'] as $part) {
    //         if (!empty($this->extractMacros(
    //             (string) ($parts[$part] ?? '')
    //         ))) {
    //             throw new InvalidArgumentException(
    //                 'Macros are not allowed in URL authority.'
    //             );
    //         }
    //     }

    //     if (
    //         isset($parts['user']) ||
    //         isset($parts['pass']) ||
    //         isset($parts['fragment'])
    //     ) {
    //         throw new InvalidArgumentException(
    //             'URL credentials and fragments are not allowed.'
    //         );
    //     }
    // }

    public function renderArray(
        array $template,
        array $data
    ): array {
        $result = [];

        foreach ($template as $key => $value) {
            if (is_array($value)) {
                $result[$key] = $this->renderArray(
                    $value,
                    $data
                );

                continue;
            }

            if (is_string($value)) {
                $result[$key] = $this->renderString(
                    $value,
                    $data
                );

                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }

    public function buildMacroData(
        Conversion $conversion,
        PostbackEvent $event,
        string $eventId,
        string $currency,
        string $commission
    ): array {
        return [
            'conversion_id' => $conversion->id,

            'conversion_code' => $conversion->code,

            'order_code' => $conversion->order_code,

            'product_code' => $conversion->product_code,

            'product_name' => $conversion->product_name,

            'unit_price' => $conversion->unit_price,

            'quantity' => $conversion->quantity,

            'sale_amount' => bcmul(
                (string) $conversion->unit_price,
                (string) $conversion->quantity,
                2
            ),

            'commission' => $commission,

            'status' => $conversion->status,

            'campaign_id' => $conversion->campaign_id,

            'publisher_id' => $conversion->user_id,

            'click_id' => $conversion->click_id,

            'click_time' => $conversion->click_time,

            'order_time' => $conversion->order_time,

            'sub1' => $conversion->sub1,

            'sub2' => $conversion->sub2,

            'sub3' => $conversion->sub3,

            'sub4' => $conversion->sub4,

            'currency' => $currency,

            'event' => $event->value,

            'event_id' => $eventId,
        ];
    }

    public function render(
        PostbackConfig $config,
        array $data
    ): array {
        $this->templateService->validateUrlTemplate($config->url);

        $url = $this->renderString(
            $config->url,
            $data,
            true
        );

        $headers = $this->renderArray(
            $config->headers ?? [],
            $data
        );

        $payload = $config->method === PostbackMethod::POST
            ? $this->renderArray(
                $config->body ?? [],
                $data
            )
            : null;

        return [
            'url' => $url,

            'method' => $config->method->value,

            'headers' => $headers,

            'payload' => $payload,
        ];
    }
}