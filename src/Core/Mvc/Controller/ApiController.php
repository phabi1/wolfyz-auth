<?php 

namespace App\Core\Mvc\Controller;

use App\Core\Http\JsonResponse;

class ApiController extends AbstractController
{
    public function dispatch($action, $request)
    {
        $response = parent::dispatch($action, $request);
        if (is_array($response)) {
            return new JsonResponse($response);
        }
        return $response;
    }
}