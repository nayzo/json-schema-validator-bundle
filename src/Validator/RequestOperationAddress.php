<?php

declare(strict_types=1);

namespace Nayzo\JsonSchemaValidatorBundle\Validator;

use League\OpenAPIValidation\PSR7\Exception\Validation\InvalidPath;
use League\OpenAPIValidation\PSR7\OperationAddress;

/**
 * @internal
 */
final class RequestOperationAddress extends OperationAddress
{
    /**
     * @param list<string> $serverPaths
     */
    public function __construct(string $template, string $method, private readonly array $serverPaths, private readonly ?string $pathInfo)
    {
        parent::__construct($template, $method);
    }

    /**
     * @return array<string, string>
     */
    public function parseParams(string $url): array
    {
        // Symfony routes against path info; the PSR bridge also includes the application's base URL.
        $path = $this->pathInfo ?? $url;
        [$operationPattern, $names] = self::pathPattern($this->path(), captureParameters: true);

        foreach ($this->serverPaths as $serverPath) {
            [$prefixPattern] = self::pathPattern($serverPath, captureParameters: false);
            if (1 !== preg_match('~\A' . $prefixPattern . $operationPattern . '/?\z~', $path, $matches)) {
                continue;
            }

            $parameters = [];
            foreach ($names as $index => $name) {
                $parameters[$name] = rawurldecode($matches[$index + 1]);
            }

            return $parameters;
        }

        throw InvalidPath::becausePathDoesNotMatchPattern($path, $this);
    }

    /**
     * @return array{string, list<string>}
     */
    private static function pathPattern(string $template, bool $captureParameters): array
    {
        $pattern = '';
        $names = [];
        $parts = preg_split('~\{([^/{}]+)\}~', $template, -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [$template];

        foreach ($parts as $index => $part) {
            if (0 === $index % 2) {
                $pattern .= preg_quote($part, '~');
            } elseif (!$captureParameters) {
                $pattern .= '[^/]+';
            } else {
                $names[] = $part;
                $pattern .= '([^/]+)';
            }
        }

        return [$pattern, $names];
    }
}
