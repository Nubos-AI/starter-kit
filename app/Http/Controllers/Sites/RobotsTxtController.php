<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sites;

use App\Http\Controllers\Abstracts\Controller;
use App\Support\Sites\RobotsTxtProviders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RobotsTxtController extends Controller
{
    public function __construct(private readonly RobotsTxtProviders $providers) {}

    public function __invoke(Request $request): Response
    {
        return new Response($this->providers->contentFor($request), Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
