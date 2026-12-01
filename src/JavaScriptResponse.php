<?php

declare(strict_types=1);

namespace ProQualEx\JavaScriptFormatters\Laravel;

use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use ProQualEx\JavaScriptFormatters\Core\JavaScriptOutputFormatterOptions;
use ProQualEx\JavaScriptFormatters\Core\JavaScriptSerializer;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class JavaScriptResponse
{
    public function __construct(private readonly JavaScriptSerializer $serializer) {}

    public function handle(Request $request, Closure $next): Response
    {
        $format = $request->query('format');
        $options = null;
        $invalidOption = null;

        if (is_string($format) && strcasecmp($format, 'js') === 0) {
            try {
                $options = $this->optionsFromQuery($request);
            } catch (InvalidArgumentException $error) {
                $invalidOption = $error->getMessage();
            }
        }

        return $invalidOption === null
            ? $this->respond($request, $next($request), $options)
            : response()->json(['message' => $invalidOption], 422);
    }

    private function optionsFromQuery(Request $request): JavaScriptOutputFormatterOptions
    {
        $exportAsDefault = $this->isTrue($request->query('export'));
        $declaration = $exportAsDefault ? 'const' : ($request->query('declaration') ?? 'const');
        $name = $exportAsDefault ? 'value' : ($request->query('name') ?? 'value');

        return new JavaScriptOutputFormatterOptions(
            writeCompacted: $this->isTrue($request->query('minimized')),
            quotePropertyNames: $this->isTrue($request->query('quoted')),
            declarationKind: is_string($declaration)
                ? strtolower($declaration)
                : throw new InvalidArgumentException('The declaration must be const, let, or var.'),
            bindingName: is_string($name)
                ? $name
                : throw new InvalidArgumentException('The name must be a valid JavaScript identifier.'),
            exportAsDefault: $exportAsDefault,
        );
    }

    private function isTrue(mixed $value): bool
    {
        return is_string($value) && strcasecmp($value, 'true') === 0;
    }

    private function respond(Request $request, Response $response, ?JavaScriptOutputFormatterOptions $options): Response
    {
        if ($options !== null
            && $response instanceof JsonResponse && $response->isSuccessful() && ! $response->isEmpty()
            && preg_match('~^[^/;]+/(?:[^;]+\+)?json(?:\s*;|$)~i', $response->headers->get('Content-Type', ''))
        ) {
            $body = $request->isMethod('HEAD') ? '' : $this->serializer->serializeJson(
                $response->getContent(),
                $options,
            );
            $formatted = new Response($body, $response->getStatusCode());
            $formatted->headers = clone $response->headers;
            $formatted->headers->set('Content-Type', 'text/javascript; charset=utf-8');

            foreach (['Content-Length', 'ETag', 'Content-MD5', 'Content-Digest', 'Repr-Digest', 'Digest'] as $header) {
                $formatted->headers->remove($header);
            }

            $response = $formatted;
        }

        return $response;
    }
}
