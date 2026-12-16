<?php

declare(strict_types=1);

namespace App\Http;

use App\Fund\FundRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** GET /funds/{sedol} */
final class ShowFundHandler
{
    public function __construct(private readonly FundRepository $repository)
    {
    }

    /** @param array<string, string> $args */
    public function __invoke(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $args,
    ): ResponseInterface {
        $fund = $this->repository->findBySedol(strtoupper($args['sedol']));

        if ($fund === null) {
            // The request is not echoed back: it may not even be valid UTF-8.
            return ProblemDetails::response(404, 'No fund has that SEDOL.');
        }

        return JsonResponse::write($response, ['data' => FundResource::toArray($fund)]);
    }
}
