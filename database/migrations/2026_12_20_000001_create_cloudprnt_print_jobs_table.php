<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function getConnection(): ?string
    {
        return config('receipt-printer-cloudprnt.connection');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create(config('receipt-printer-cloudprnt.tables.print_job'), static function (Blueprint $table): void {
            $table->id();
            $table->string('token', 64);
            $table->string('printer_mac', 32);
            $table->string('media_type');
            // Base64, because not every database accepts binary data through Laravel.
            $table->longText('payload');
            $table->string('status', 16);
            $table->dateTime('created_at');
            $table->dateTime('downloaded_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->string('result_code')->nullable();

            $table->unique(['printer_mac', 'token']);
            $table->index(['printer_mac', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(config('receipt-printer-cloudprnt.tables.print_job'));
    }
};
