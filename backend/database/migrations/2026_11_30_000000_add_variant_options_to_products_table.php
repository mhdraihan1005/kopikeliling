<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Drink variants (size, sugar level, ice level). Each product decides
     * which options it offers; food products simply leave them all off.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('has_size_option')->default(false)->after('category');
            $table->integer('large_price_extra')->default(5000)->after('has_size_option');
            $table->boolean('has_sugar_option')->default(false)->after('large_price_extra');
            $table->boolean('has_ice_option')->default(false)->after('has_sugar_option');
        });

        // Existing menu is all coffee: give drinks size + sugar options,
        // and ice only to cold drinks. Admin can change this per product.
        DB::table('products')
            ->whereIn('category', ['Coffee', 'Hot Coffee', 'Cold Coffee', 'Specialty'])
            ->update(['has_size_option' => true, 'has_sugar_option' => true]);

        DB::table('products')
            ->where('category', 'Cold Coffee')
            ->update(['has_ice_option' => true]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['has_size_option', 'large_price_extra', 'has_sugar_option', 'has_ice_option']);
        });
    }
};
