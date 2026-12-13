<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Billing;

use App\Http\Responses\ApiResponse;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Http\JsonResponse;

/** Show which payment gateways are set up. */
final readonly class PaymentGatewayController
{
    public function __construct(private PaymentManager $payments) {}

    /** Show them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->payments->summary());
    }
}
