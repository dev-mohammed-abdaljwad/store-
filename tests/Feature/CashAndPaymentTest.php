<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashAndPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // Since seed already sets up opening balance, we will test the exceptions or success flows.
        $this->seed();
        $this->owner = User::where('email', 'store@ayad.com')->first();
    }

    public function test_cannot_set_opening_balance_twice()
    {
        $response = $this->actingAs($this->owner)->postJson('/api/store/cash/opening-balance', [
            'amount' => 1000,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('opening_balance');
    }

    public function test_can_get_current_balance()
    {
        $response = $this->actingAs($this->owner)->getJson('/api/store/cash/balance');

        $response->assertStatus(200);
        $this->assertArrayHasKey('balance', $response->json());
        // Seeder maths:
        // Opening = 50000
        // Purchase paid = 5000 (OUT)
        // Sale paid = 1000 (IN)
        // Customer Payment = 500 (IN)
        // Expected: 50000 - 5000 + 1000 + 500 = 46500.
        $this->assertEquals(46500, collect($response->json('balance'))->first() ?? $response->json('balance'));
    }

    public function test_can_get_daily_report()
    {
        $date = today()->toDateString();
        $response = $this->actingAs($this->owner)->getJson("/api/store/cash/daily-report?date={$date}");

        $response->assertStatus(200);
        $this->assertArrayHasKey('net', $response->json());
        $this->assertArrayHasKey('transactions', $response->json());
        $this->assertGreaterThan(0, count($response->json('transactions')));
    }

    public function test_can_collect_payment_from_customer()
    {
        $customer = Customer::first();

        $response = $this->actingAs($this->owner)->postJson('/api/store/payments/customer', [
            'party_id' => $customer->id,
            'amount' => 500,
            'notes' => 'Direct payment',
        ]);

        $response->assertStatus(200);

        // Balance should increase by 500
        $balanceResponse = $this->actingAs($this->owner)->getJson('/api/store/cash/balance');
        $this->assertEquals(47000, $balanceResponse->json('balance'));
    }

    public function test_can_pay_supplier()
    {
        $supplier = Supplier::first();

        $response = $this->actingAs($this->owner)->postJson('/api/store/payments/supplier', [
            'party_id' => $supplier->id,
            'amount' => 2000,
            'notes' => 'Pay to supplier',
        ]);

        $response->assertStatus(200);

        // Balance should decrease by 2000
        $balanceResponse = $this->actingAs($this->owner)->getJson('/api/store/cash/balance');
        $this->assertEquals(44500, $balanceResponse->json('balance'));
    }

    public function test_can_list_cash_transactions_with_filters()
    {
        $this->actingAs($this->owner)->postJson('/api/store/cash/transactions', [
            'type' => 'out',
            'amount' => 1500,
            'description' => 'إيجار المحل',
            'transaction_date' => '2026-12-05',
        ])->assertStatus(201);

        $this->actingAs($this->owner)->postJson('/api/store/cash/transactions', [
            'type' => 'in',
            'amount' => 2500,
            'description' => 'إيداع رأس مال',
            'transaction_date' => '2026-12-06',
        ])->assertStatus(201);

        $response = $this->actingAs($this->owner)->getJson(
            '/api/store/cash/transactions?type=out&search=إيجار&from_date=2026-12-05&to_date=2026-12-05&per_page=25'
        );

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'current_page',
                    'per_page',
                    'total',
                    'last_page',
                    'data' => [
                        '*' => [
                            'id',
                            'type',
                            'description',
                            'amount',
                            'transaction_date',
                            'reference_type',
                        ],
                    ],
                ],
                'total_in',
                'total_out',
                'net',
            ]);

        $this->assertEquals(0, $response->json('total_in'));
        $this->assertEquals(1500, $response->json('total_out'));
        $this->assertEquals(-1500, $response->json('net'));
        $this->assertCount(1, $response->json('data.data'));
    }
}
