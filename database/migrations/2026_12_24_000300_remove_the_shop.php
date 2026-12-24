<?php

// RelaRiC 2.0.0 - the shop module goes (openric/relaric#39), deprecated since 1.10.5: taking payment is not an
// archive's work (MODULES.md). Before its tables are dropped, every order an institution took is written, with its
// lines and payments, to a JSON file under storage/app/shop-archive, so past orders stay readable after the upgrade
// (docs/help/upgrading-to-2.md). Carts, download links, prices and the PayFast settings are not kept: none of them is
// a record of what was sold, and the settings hold secrets. The reproductions service keeps its own prices and
// payments, and takes its currency from the institution.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Dropped in this order, so no foreign key is left pointing at a table already gone. */
    private const TABLES = ['download_tokens', 'payments', 'order_items', 'cart_items', 'orders', 'product_prices', 'product_types', 'shop_settings'];

    public function up(): void
    {
        if (Schema::hasTable('orders') && DB::table('orders')->exists()) {
            self::archive(storage_path('app/shop-archive/orders-'.now()->format('Y-m-d-His').'.json'));
        }
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** A removal is not undone: the archive keeps the orders, and 1.10 is the release that still has the shop. */
    public function down(): void {}

    /** Every order, oldest first, by institution, with its status, lines and payments as they were kept. */
    public static function archive(string $path): void
    {
        $concepts = DB::table('concepts')->pluck('notation', 'id');
        $institutions = DB::table('institutions')->pluck('name', 'id');
        $items = DB::table('order_items')->orderBy('created_at')->get()->groupBy('order_id');
        $payments = DB::table('payments')->whereNotNull('order_id')->orderBy('created_at')->get()->groupBy('order_id');
        $orders = DB::table('orders')->orderBy('created_at')->get()->map(fn ($o) => [
            'institution' => $institutions[$o->institution_id] ?? $o->institution_id,
            'reference' => $o->reference, 'status' => $concepts[$o->status_id] ?? null, 'currency' => $o->currency,
            'subtotal' => $o->subtotal, 'vat_amount' => $o->vat_amount, 'total' => $o->total,
            'customer_name' => $o->customer_name, 'customer_email' => $o->customer_email, 'customer_phone' => $o->customer_phone,
            'billing_address' => $o->billing_address, 'shipping_address' => $o->shipping_address, 'notes' => $o->notes,
            'payment_reference' => $o->payment_reference, 'created_at' => $o->created_at, 'paid_at' => $o->paid_at,
            'completed_at' => $o->completed_at, 'cancelled_at' => $o->cancelled_at,
            'items' => ($items[$o->id] ?? collect())->map(fn ($i) => ['record_resource_id' => $i->record_resource_id, 'record_title' => $i->record_title,
                'product_name' => $i->product_name, 'quantity' => $i->quantity, 'unit_price' => $i->unit_price, 'line_total' => $i->line_total])->values()->all(),
            'payments' => ($payments[$o->id] ?? collect())->map(fn ($p) => ['gateway' => $p->gateway, 'transaction_id' => $p->transaction_id, 'amount' => $p->amount,
                'currency' => $p->currency, 'status' => $concepts[$p->status_id] ?? null, 'refused_because' => $p->refused_because, 'paid_at' => $p->paid_at,
                'created_at' => $p->created_at])->values()->all(),
        ]);
        File::ensureDirectoryExists(dirname($path), 0770);
        File::put($path, json_encode(['archived_at' => now()->toIso8601String(), 'reason' => 'The shop module was removed in RelaRiC 2.0.0.',
            'orders' => $orders->groupBy('institution')->all()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        chmod($path, 0640);
    }
};
