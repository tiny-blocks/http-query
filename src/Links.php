<?php

declare(strict_types=1);

namespace TinyBlocks\HttpQuery;

use TinyBlocks\Collection\Collection;
use TinyBlocks\Http\Exceptions\LinkUriIsInvalid;
use TinyBlocks\Http\Link;
use TinyBlocks\Http\LinkRelation;
use TinyBlocks\HttpQuery\Exceptions\CursorIsNotEncodable;
use TinyBlocks\HttpQuery\Internal\ResultUri;
use TinyBlocks\HttpQuery\Internal\WebLink;

/**
 * Navigation of a result, rendered as a JSON:API body links object or an RFC 8288 Link header.
 *
 * <p>It renders uniformly over a {@see Navigation}, building each URI from the given filter, sort, and
 * preserved parameters plus the pagination of the self link and of every target, so the filter, the
 * sort, and the preserved parameters are kept in every URI. The self link is built from the page's own
 * current pagination, so a cursor page renders a cursor self and an offset page renders an offset
 * self.</p>
 */
final readonly class Links
{
    /**
     * @param Collection<WebLink> $links
     */
    private function __construct(private WebLink $self, private Collection $links)
    {
    }

    /**
     * Creates a Links from the sort, the page pagination, the filter, the base URI, and the navigation.
     *
     * <p>A query of the base URI is kept in every URI, without <code>filter</code>, <code>sort</code>,
     * <code>page</code>, and the preserved parameters. A fragment goes to the end.</p>
     *
     * @param Sort $sort The sort preserved in every URI.
     * @param Pagination $self The page's own current pagination, rendered as the self link.
     * @param Filter $filter The filter preserved in every URI.
     * @param string $baseUri The base URI the navigation URIs are built on. Its path is enough.
     * @param Navigation $navigation The navigation the result exposes.
     * @param PreservedParameters|null $preserved The query parameters preserved in every URI, or null for none.
     * @return Links The navigation for the result.
     * @throws CursorIsNotEncodable If an ordering key value of a cursor pagination cannot be written as JSON.
     */
    public static function from(
        Pagination $self,
        Sort $sort,
        Filter $filter,
        string $baseUri,
        Navigation $navigation,
        ?PreservedParameters $preserved = null
    ): Links {
        $uri = ResultUri::from(
            sort: $sort,
            filter: $filter,
            baseUri: $baseUri,
            preserved: ($preserved ?? PreservedParameters::from(parameters: []))
        );
        $current = new WebLink(uri: $uri->at(pagination: $self), relation: LinkRelation::SELF);

        /** @var Collection<WebLink> $links */
        $links = $navigation->targets()->map(
            transformations: static fn(NavigationTarget $target): WebLink => new WebLink(
                uri: $uri->at(pagination: $target->target()),
                relation: $target->relation()
            )
        );

        return new Links(self: $current, links: $links);
    }

    /**
     * Returns the navigation as the JSON:API body links object.
     *
     * @return array<string, string> The present relations mapped to their URIs, self first.
     */
    public function toArray(): array
    {
        return $this->links->reduce(
            initial: [$this->self->relation->value => $this->self->uri],
            accumulator: static fn(array $body, WebLink $link): array => [
                ...$body,
                $link->relation->value => $link->uri
            ]
        );
    }

    /**
     * Returns the navigation as an RFC 8288 Link header.
     *
     * @return Link The Link folding self plus every navigation target.
     * @throws LinkUriIsInvalid If the base URI makes a link that is blank or has a line break or an angle bracket.
     */
    public function toHeader(): Link
    {
        return $this->links->reduce(
            initial: Link::to(uri: $this->self->uri, relation: $this->self->relation),
            accumulator: static fn(Link $carry, WebLink $link): Link => $carry->and(
                uri: $link->uri,
                relation: $link->relation
            )
        );
    }
}
