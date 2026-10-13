<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('special_orders', function (Blueprint $table): void {
            $table->decimal('merchandiser_price_multiplier', 4, 2)->nullable()->after('receive_delay_days');
            $table->decimal('merchandiser_price_cad', 10, 2)->nullable()->after('merchandiser_price_multiplier');
        });

        $this->renamePriceMultiplierColumn('price_multiplier', 'our_price_multiplier');
    }

    public function down(): void
    {
        $this->renamePriceMultiplierColumn('our_price_multiplier', 'price_multiplier');

        Schema::table('special_orders', function (Blueprint $table): void {
            $table->dropColumn(['merchandiser_price_multiplier', 'merchandiser_price_cad']);
        });
    }

    private function renamePriceMultiplierColumn(string $from, string $to): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('special_orders', function (Blueprint $table) use ($from, $to): void {
                $table->renameColumn($from, $to);
            });

            return;
        }

        DB::statement(sprintf(
            'ALTER TABLE special_orders CHANGE %s %s DECIMAL(4,2) NULL',
            $from,
            $to,
        ));
    }
};
