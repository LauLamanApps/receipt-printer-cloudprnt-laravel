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
        Schema::connection($this->getConnection())->create(config('receipt-printer-cloudprnt.tables.printer'), static function (Blueprint $table): void {
            $table->string('mac', 17)->primary();
            $table->string('name')->nullable();
            $table->string('unique_id')->nullable();
            $table->string('status_code');
            $table->string('raw_status')->nullable();
            $table->boolean('printing_in_progress');
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            $table->string('client_type')->nullable();
            $table->string('client_version')->nullable();
            $table->text('media_types')->nullable();
            $table->double('paper_width_mm')->nullable();
            $table->double('print_width_mm')->nullable();
            $table->dateTime('details_requested_at')->nullable();
            $table->dateTime('details_received_at')->nullable();
            $table->string('model')->nullable();
            $table->smallInteger('configured_paper_width_mm')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(config('receipt-printer-cloudprnt.tables.printer'));
    }
};
