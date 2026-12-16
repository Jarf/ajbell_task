<?php

declare(strict_types=1);

namespace App\Http;

use App\Fund\FundRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** GET /funds */
final class ListFundsHandler
{
    public function __construct(private readonly FundRepository $repository)
    {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $page = $this->repository->search(ListFundsQuery::parse($request->getUri()->getQuery()));

        return JsonResponse::write($response, [
            'data' => array_map(FundResource::toArray(...), $page->funds),
            'meta' => [
                'page' => $page->page,
                'perPage' => $page->perPage,
                'total' => $page->total,
                'totalPages' => $page->totalPages(),
                // Across all funds, not only those matching the filters.
                'lastRefreshedAt' => $this->repository->lastRefreshedAt()?->format(DATE_ATOM),
            ],
        ]);
    }
}
