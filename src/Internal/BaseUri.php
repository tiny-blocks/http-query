<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery\Internal;

final readonly class BaseUri
{
    private const string RENDERED = 'page&sort&filter&%s';

    private function __construct(private string $path, private string $query, private string $fragment)
    {
    }

    public static function from(string $uri): BaseUri
    {
        [$target, $fragment] = [...explode('#', $uri, 2), ''];
        [$path, $query] = [...explode('?', $target, 2), ''];

        return new BaseUri(path: $path, query: $query, fragment: $fragment);
    }

    public function withQuery(string $query): string
    {
        $template = $this->fragment === '' ? '%s?%s' : '%s?%s#%s';

        return sprintf($template, $this->path, $query, $this->fragment);
    }

    public function queryBeside(string $preserved): string
    {
        $template = self::RENDERED;
        $rendered = [];

        foreach (explode('&', sprintf($template, $preserved)) as $pair) {
            parse_str($pair, $parameter);
            $rendered += $parameter;
        }

        return implode('&', array_filter(
            explode('&', $this->query),
            static function (string $pair) use ($rendered): bool {
                parse_str($pair, $parameter);

                return array_diff_key($parameter, $rendered) !== [];
            }
        ));
    }
}
