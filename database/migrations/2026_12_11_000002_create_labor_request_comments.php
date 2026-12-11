<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps every artisan selection comment (Procurement's reason for the
 * recommended artisan, the MD's return or approval note) instead of one
 * field that each new decision overwrote.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('labor_request_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('labor_request_id')->constrained('labor_requests')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stage', 50);
            $table->text('comment');
            $table->timestamps();
        });

        // Carry over the last MD comment each request still has
        $rows = DB::table('labor_requests')->whereNotNull('selection_comment')->where('selection_comment', '!=', '')->get();
        foreach ($rows as $row) {
            DB::table('labor_request_comments')->insert([
                'labor_request_id' => $row->id,
                'user_id' => $row->selection_decided_by,
                'stage' => $row->selection_status === 'approved' ? 'Artisan approved by MD' : 'Returned by MD',
                'comment' => $row->selection_comment,
                'created_at' => $row->selection_decided_at ?? $row->updated_at,
                'updated_at' => $row->selection_decided_at ?? $row->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('labor_request_comments');
    }
};
