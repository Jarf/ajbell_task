<?php

declare(strict_types=1);

namespace App\Http;

use App\Fund\FundRepository;
use Closure;
use Slim\App;
use Slim\Psr7\Factory\ResponseFactory;

/** Builds the Slim app: routes, then routing, then error handling outermost. */
final class AppFactory
{
    /**
     * @param Closure(string): void $log
     *
     * @return App<null>
     */
    public static function create(FundRepository $repository, Closure $log): App
    {
        $app = new App(new ResponseFactory());
        $app->get('/health', new HealthHandler($repository, $log));
        $app->get('/funds', new ListFundsHandler($repository));
        $app->get('/funds/{sedol}', new ShowFundHandler($repository));

        $app->addRoutingMiddleware();
        $app->addErrorMiddleware(false, false, false)->setDefaultErrorHandler(new ErrorHandler($log));

        return $app;
    }
}
