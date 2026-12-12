<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Tests\TestCase;

class PurchaseInvoiceMatchingApiContractTest extends TestCase
{
    public function test_purchase_invoice_matching_routes_are_registered(): void
    {
        $this->assertNotNull($this->route('api.purchasing.invoices.index'));
        $this->assertNotNull($this->route('api.purchasing.invoices.show'));
        $this->assertNotNull($this->route('api.purchasing.invoices.match-allocations.store'));
        $this->assertNotNull($this->route('api.purchasing.invoices.disputes.store'));
    }

    public function test_purchase_invoice_matching_routes_require_authentication(): void
    {
        foreach ([
            'api.purchasing.invoices.index',
            'api.purchasing.invoices.show',
            'api.purchasing.invoices.match-allocations.store',
            'api.purchasing.invoices.disputes.store',
        ] as $name) {
            $route = $this->route($name);

            $this->assertContains('auth:sanctum', $route->gatherMiddleware(), $name);
        }
    }

    public function test_matching_write_routes_use_idempotency_middleware(): void
    {
        foreach ([
            'api.purchasing.invoices.match-allocations.store',
            'api.purchasing.invoices.disputes.store',
        ] as $name) {
            $route = $this->route($name);

            $this->assertContains('idempotency', $route->gatherMiddleware(), $name);
        }
    }

    private function route(string $name): ?Route
    {
        return app('router')->getRoutes()->getByName($name);
    }
}
