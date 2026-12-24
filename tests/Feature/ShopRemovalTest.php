<?php

// RelaRiC - the shop's removal in 2.0.0 (openric/relaric#39): an installation's past orders, with their lines and
// payments, are written to a file before the shop's tables go, and reproductions carry on in the institution's
// currency. The orders tables are made here as 1.10 had them, since a fresh database never has them.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Models\Institution;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShopRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_upgrade_keeps_past_orders_in_a_file_and_drops_the_shop_tables(): void
    {
        $this->loadBundledVocabularies();
        $this->assertFalse(Schema::hasTable('orders'), 'a fresh 2.0 database has no shop');
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://riverside.example.org']);
        $paid = DB::table('concepts')->value('id');
        Schema::create('orders', function (Blueprint $t) {
            $t->uuid('id')->primary();
            foreach (['institution_id', 'status_id'] as $c) {
                $t->uuid($c);
            }
            foreach (['reference', 'currency', 'subtotal', 'vat_amount', 'total', 'customer_name', 'customer_email', 'customer_phone', 'billing_address', 'shipping_address', 'notes', 'payment_reference'] as $c) {
                $t->text($c)->nullable();
            }
            $t->timestampsTz();
            foreach (['paid_at', 'completed_at', 'cancelled_at'] as $c) {
                $t->timestampTz($c)->nullable();
            }
        });
        Schema::create('order_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('order_id')->constrained('orders');
            $t->uuid('record_resource_id')->nullable();
            foreach (['record_title', 'product_name', 'quantity', 'unit_price', 'line_total'] as $c) {
                $t->text($c)->nullable();
            }
            $t->timestampsTz();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('order_id')->nullable()->constrained('orders');
            $t->uuid('status_id');
            foreach (['gateway', 'transaction_id', 'amount', 'currency', 'refused_because'] as $c) {
                $t->text($c)->nullable();
            }
            $t->timestampTz('paid_at')->nullable();
            $t->timestampsTz();
        });
        $order = (string) Str::uuid();
        DB::table('orders')->insert(['id' => $order, 'institution_id' => $institution->id, 'status_id' => $paid, 'reference' => 'ORD-20261201-0001',
            'currency' => 'ZAR', 'total' => '115.00', 'customer_name' => 'Rita Reader', 'customer_email' => 'rita@example.org', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_items')->insert(['id' => (string) Str::uuid(), 'order_id' => $order, 'record_title' => 'Letter of 3 May 1921', 'product_name' => 'Digital copy',
            'quantity' => '1', 'unit_price' => '100.00', 'line_total' => '100.00', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('payments')->insert(['id' => (string) Str::uuid(), 'order_id' => $order, 'status_id' => $paid, 'gateway' => 'payfast', 'transaction_id' => '1089250',
            'amount' => '115.00', 'currency' => 'ZAR', 'created_at' => now(), 'updated_at' => now()]);

        $before = File::glob(storage_path('app/shop-archive/orders-*.json'));
        (require database_path('migrations/2026_12_24_000300_remove_the_shop.php'))->up();
        $written = array_values(array_diff(File::glob(storage_path('app/shop-archive/orders-*.json')), $before));

        $this->assertCount(1, $written);
        try {
            $archive = json_decode(File::get($written[0]), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('0640', substr(sprintf('%o', fileperms($written[0])), -4));
            $kept = $archive['orders']['Riverside Archives'][0];
            $this->assertSame(['ORD-20261201-0001', 'Rita Reader', '115.00'], [$kept['reference'], $kept['customer_name'], $kept['total']]);
            $this->assertSame('Letter of 3 May 1921', $kept['items'][0]['record_title']);
            $this->assertSame('1089250', $kept['payments'][0]['transaction_id']);
        } finally {
            File::delete($written[0]);
        }
        foreach (['orders', 'order_items', 'payments'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
    }
}
