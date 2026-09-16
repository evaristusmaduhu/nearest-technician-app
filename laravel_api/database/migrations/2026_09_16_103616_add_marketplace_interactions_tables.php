<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('service_requests')) {
            Schema::table('service_requests', function (Blueprint $table): void {
                if (! Schema::hasColumn('service_requests', 'payment_id')) {
                    $table->foreignId('payment_id')->nullable()->after('accepted_quote_id')->constrained('payments')->nullOnDelete();
                }
                if (! Schema::hasColumn('service_requests', 'payment_status')) {
                    $table->string('payment_status', 32)->default('UNPAID')->index()->after('payment_id');
                }
                if (! Schema::hasColumn('service_requests', 'paid_at')) {
                    $table->timestamp('paid_at')->nullable()->after('payment_status');
                }
            });
        }

        if (! Schema::hasTable('service_request_attachments')) {
            Schema::create('service_request_attachments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('uploaded_by_technician_id')->nullable()->constrained('technicians')->nullOnDelete();
                $table->string('type', 32)->index();
                $table->string('path');
                $table->string('original_name')->nullable();
                $table->string('mime_type', 120);
                $table->unsignedInteger('size');
                $table->string('status', 32)->default('ACTIVE')->index();
                $table->timestamps();

                $table->index(['service_request_id', 'status']);
            });
        }

        if (! Schema::hasTable('conversations')) {
            Schema::create('conversations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('service_request_id')->nullable()->unique()->constrained()->cascadeOnDelete();
                $table->string('status', 32)->default('ACTIVE')->index();
                $table->timestamp('last_message_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('conversation_participants')) {
            Schema::create('conversation_participants', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('technician_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('role', 32)->index();
                $table->timestamp('last_read_at')->nullable();
                $table->timestamps();

                $table->unique(['conversation_id', 'user_id']);
                $table->unique(['conversation_id', 'technician_id']);
                $table->index(['user_id', 'role']);
                $table->index(['technician_id', 'role']);
            });
        }

        if (! Schema::hasTable('messages')) {
            Schema::create('messages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
                $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('sender_technician_id')->nullable()->constrained('technicians')->nullOnDelete();
                $table->string('type', 32)->default('text')->index();
                $table->text('body')->nullable();
                $table->json('data')->nullable();
                $table->string('attachment_path')->nullable();
                $table->string('status', 32)->default('SENT')->index();
                $table->timestamps();

                $table->index(['conversation_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('favorites')) {
            Schema::create('favorites', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('fundi_id')->constrained('technicians')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['customer_id', 'fundi_id']);
                $table->index(['fundi_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('notification_preferences')) {
            Schema::create('notification_preferences', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
                $table->boolean('job_alerts')->default(true);
                $table->boolean('chat')->default(true);
                $table->boolean('marketing')->default(false);
                $table->boolean('payment')->default(true);
                $table->boolean('account')->default(true);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('service_request_attachments');

        if (Schema::hasTable('service_requests')) {
            Schema::table('service_requests', function (Blueprint $table): void {
                if (Schema::hasColumn('service_requests', 'payment_id')) {
                    $table->dropConstrainedForeignId('payment_id');
                }
                foreach (['payment_status', 'paid_at'] as $column) {
                    if (Schema::hasColumn('service_requests', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
