<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_categories')) {
            Schema::create('service_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('name_sw')->nullable();
                $table->text('description')->nullable();
                $table->text('description_sw')->nullable();
                $table->string('icon')->nullable();
                $table->string('image')->nullable();
                $table->string('status', 32)->default('active')->index();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_subcategories')) {
            Schema::create('service_subcategories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('service_category_id')->constrained('service_categories')->cascadeOnDelete();
                $table->string('name');
                $table->string('name_sw')->nullable();
                $table->text('description')->nullable();
                $table->text('description_sw')->nullable();
                $table->string('icon')->nullable();
                $table->string('image')->nullable();
                $table->string('status', 32)->default('active')->index();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('services')) {
            Schema::create('services', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('service_category_id')->constrained('service_categories')->cascadeOnDelete();
                $table->foreignId('service_subcategory_id')->nullable()->constrained('service_subcategories')->nullOnDelete();
                $table->string('name');
                $table->string('name_sw')->nullable();
                $table->text('description')->nullable();
                $table->text('description_sw')->nullable();
                $table->string('icon')->nullable();
                $table->string('image')->nullable();
                $table->string('pricing_mode', 32)->default('QUOTE_REQUIRED')->index();
                $table->unsignedInteger('fixed_price_amount')->nullable();
                $table->string('currency', 3)->default('TZS');
                $table->string('status', 32)->default('active')->index();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->timestamps();

                $table->index(['service_category_id', 'status']);
                $table->index(['service_subcategory_id', 'status']);
            });
        }

        if (! Schema::hasTable('customer_locations')) {
            Schema::create('customer_locations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
                $table->string('label', 80)->default('Home');
                $table->string('address')->nullable();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->string('country', 80)->default('Tanzania');
                $table->string('region', 120)->nullable();
                $table->string('district', 120)->nullable();
                $table->string('ward', 120)->nullable();
                $table->string('landmark')->nullable();
                $table->boolean('is_default')->default(false)->index();
                $table->timestamps();

                $table->index(['customer_id', 'is_default']);
            });
        }

        $this->expandTechniciansTable();
        $this->expandServiceRequestsTable();

        if (! Schema::hasTable('fundi_services')) {
            Schema::create('fundi_services', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
                $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
                $table->boolean('is_primary')->default(false)->index();
                $table->string('status', 32)->default('active')->index();
                $table->timestamps();

                $table->unique(['technician_id', 'service_id']);
                $table->index(['service_id', 'status']);
            });
        }

        if (! Schema::hasTable('service_request_candidates')) {
            Schema::create('service_request_candidates', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('fundi_id')->constrained('technicians')->cascadeOnDelete();
                $table->decimal('distance_km', 8, 2)->nullable();
                $table->unsignedInteger('rank')->default(0)->index();
                $table->string('status', 32)->default('NOTIFIED')->index();
                $table->timestamp('notified_at')->nullable();
                $table->timestamp('responded_at')->nullable();
                $table->timestamps();

                $table->unique(['service_request_id', 'fundi_id']);
                $table->index(['fundi_id', 'status']);
            });
        }

        if (! Schema::hasTable('quotes')) {
            Schema::create('quotes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('fundi_id')->constrained('technicians')->cascadeOnDelete();
                $table->unsignedInteger('labor_amount')->default(0);
                $table->unsignedInteger('materials_amount')->default(0);
                $table->unsignedInteger('transport_amount')->default(0);
                $table->unsignedInteger('other_amount')->default(0);
                $table->unsignedInteger('total_amount')->default(0)->index();
                $table->string('currency', 3)->default('TZS');
                $table->text('description')->nullable();
                $table->string('estimated_duration')->nullable();
                $table->timestamp('valid_until')->nullable()->index();
                $table->string('status', 32)->default('PENDING')->index();
                $table->timestamp('accepted_at')->nullable();
                $table->timestamps();

                $table->index(['service_request_id', 'status']);
                $table->index(['fundi_id', 'status']);
            });
        }

        if (Schema::hasTable('service_requests') && ! Schema::hasColumn('service_requests', 'accepted_quote_id')) {
            Schema::table('service_requests', function (Blueprint $table): void {
                $table->foreignId('accepted_quote_id')->nullable()->after('assigned_fundi_id')->constrained('quotes')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('reviews')) {
            Schema::create('reviews', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('fundi_id')->constrained('technicians')->cascadeOnDelete();
                $table->unsignedTinyInteger('rating');
                $table->text('comment')->nullable();
                $table->unsignedTinyInteger('professionalism_rating')->nullable();
                $table->unsignedTinyInteger('quality_rating')->nullable();
                $table->unsignedTinyInteger('punctuality_rating')->nullable();
                $table->unsignedTinyInteger('value_rating')->nullable();
                $table->string('status', 32)->default('APPROVED')->index();
                $table->timestamps();

                $table->unique(['service_request_id', 'customer_id']);
                $table->index(['fundi_id', 'status']);
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('technician_id')->nullable()->constrained()->nullOnDelete();
                $table->string('type', 80)->index();
                $table->string('title');
                $table->text('body')->nullable();
                $table->json('data')->nullable();
                $table->string('push_status', 32)->default('not_attempted')->index();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'read_at']);
                $table->index(['technician_id', 'read_at']);
            });
        }

        if (! Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('fundi_id')->nullable()->constrained('technicians')->nullOnDelete();
                $table->string('reference')->unique();
                $table->string('provider', 80)->index();
                $table->string('provider_transaction_id')->nullable()->unique();
                $table->string('purpose', 80)->index();
                $table->string('payable_type')->nullable();
                $table->unsignedBigInteger('payable_id')->nullable();
                $table->unsignedInteger('amount');
                $table->string('currency', 3)->default('TZS');
                $table->string('status', 32)->default('PENDING')->index();
                $table->json('provider_response')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();

                $table->index(['payable_type', 'payable_id']);
                $table->index(['user_id', 'purpose']);
            });
        }

        if (! Schema::hasTable('payment_events')) {
            Schema::create('payment_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
                $table->string('provider', 80)->index();
                $table->string('provider_event_id')->nullable()->unique();
                $table->string('provider_transaction_id')->nullable()->index();
                $table->string('status', 40)->index();
                $table->json('payload')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('disputes')) {
            Schema::create('disputes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
                $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reason', 120);
                $table->text('description')->nullable();
                $table->string('status', 40)->default('OPEN')->index();
                $table->foreignId('assigned_admin_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('resolution')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('user_blocks')) {
            Schema::create('user_blocks', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('blocker_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('blocked_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('reason', 120)->nullable();
                $table->timestamps();

                $table->unique(['blocker_user_id', 'blocked_user_id']);
            });
        }

        if (! Schema::hasTable('feature_flags')) {
            Schema::create('feature_flags', function (Blueprint $table): void {
                $table->id();
                $table->string('key')->unique();
                $table->boolean('enabled')->default(false)->index();
                $table->json('payload')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_flags');
        Schema::dropIfExists('user_blocks');
        Schema::dropIfExists('disputes');
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('reviews');

        if (Schema::hasTable('service_requests') && Schema::hasColumn('service_requests', 'accepted_quote_id')) {
            Schema::table('service_requests', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('accepted_quote_id');
            });
        }

        Schema::dropIfExists('quotes');
        Schema::dropIfExists('service_request_candidates');
        Schema::dropIfExists('fundi_services');

        if (Schema::hasTable('service_requests')) {
            Schema::table('service_requests', function (Blueprint $table): void {
                foreach ([
                    'request_number',
                    'service_id',
                    'category_id',
                    'title',
                    'address',
                    'country',
                    'region',
                    'district',
                    'ward',
                    'landmark',
                    'preferred_date',
                    'preferred_time',
                    'urgency',
                    'budget_min',
                    'budget_max',
                    'assigned_fundi_id',
                    'confirmed_at',
                    'on_the_way_at',
                    'arrived_at',
                    'started_at',
                    'fundi_completed_at',
                    'customer_confirmed_at',
                    'cancelled_by',
                    'cancellation_reason',
                    'cancelled_at',
                    'expired_at',
                ] as $column) {
                    if (Schema::hasColumn('service_requests', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('technicians')) {
            Schema::table('technicians', function (Blueprint $table): void {
                foreach ([
                    'display_name',
                    'bio',
                    'experience_years',
                    'verification_status',
                    'availability_status',
                    'service_radius_km',
                    'base_latitude',
                    'base_longitude',
                    'current_latitude',
                    'current_longitude',
                    'last_location_at',
                    'service_regions',
                    'average_rating',
                    'ratings_count',
                    'completed_jobs_count',
                    'response_rate',
                ] as $column) {
                    if (Schema::hasColumn('technicians', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        Schema::dropIfExists('customer_locations');
        Schema::dropIfExists('services');
        Schema::dropIfExists('service_subcategories');
        Schema::dropIfExists('service_categories');
    }

    private function expandTechniciansTable(): void
    {
        if (! Schema::hasTable('technicians')) {
            return;
        }

        Schema::table('technicians', function (Blueprint $table): void {
            if (! Schema::hasColumn('technicians', 'display_name')) {
                $table->string('display_name')->nullable()->after('name');
            }
            if (! Schema::hasColumn('technicians', 'bio')) {
                $table->text('bio')->nullable()->after('image');
            }
            if (! Schema::hasColumn('technicians', 'experience_years')) {
                $table->unsignedSmallInteger('experience_years')->nullable()->after('bio');
            }
            if (! Schema::hasColumn('technicians', 'verification_status')) {
                $table->string('verification_status', 32)->default('PENDING')->index()->after('registration_review_status');
            }
            if (! Schema::hasColumn('technicians', 'availability_status')) {
                $table->string('availability_status', 32)->default('OFFLINE')->index()->after('available');
            }
            if (! Schema::hasColumn('technicians', 'service_radius_km')) {
                $table->unsignedSmallInteger('service_radius_km')->default(15)->index()->after('longitude');
            }
            if (! Schema::hasColumn('technicians', 'base_latitude')) {
                $table->decimal('base_latitude', 10, 7)->nullable()->after('service_radius_km');
            }
            if (! Schema::hasColumn('technicians', 'base_longitude')) {
                $table->decimal('base_longitude', 10, 7)->nullable()->after('base_latitude');
            }
            if (! Schema::hasColumn('technicians', 'current_latitude')) {
                $table->decimal('current_latitude', 10, 7)->nullable()->after('base_longitude');
            }
            if (! Schema::hasColumn('technicians', 'current_longitude')) {
                $table->decimal('current_longitude', 10, 7)->nullable()->after('current_latitude');
            }
            if (! Schema::hasColumn('technicians', 'last_location_at')) {
                $table->timestamp('last_location_at')->nullable()->index()->after('last_seen_at');
            }
            if (! Schema::hasColumn('technicians', 'service_regions')) {
                $table->json('service_regions')->nullable()->after('last_location_at');
            }
            if (! Schema::hasColumn('technicians', 'average_rating')) {
                $table->decimal('average_rating', 3, 2)->default(0)->index()->after('rating');
            }
            if (! Schema::hasColumn('technicians', 'ratings_count')) {
                $table->unsignedInteger('ratings_count')->default(0)->index()->after('average_rating');
            }
            if (! Schema::hasColumn('technicians', 'completed_jobs_count')) {
                $table->unsignedInteger('completed_jobs_count')->default(0)->index()->after('ratings_count');
            }
            if (! Schema::hasColumn('technicians', 'response_rate')) {
                $table->decimal('response_rate', 5, 2)->default(0)->after('completed_jobs_count');
            }
        });

        DB::table('technicians')
            ->whereNull('base_latitude')
            ->update([
                'base_latitude' => DB::raw('latitude'),
                'base_longitude' => DB::raw('longitude'),
                'current_latitude' => DB::raw('latitude'),
                'current_longitude' => DB::raw('longitude'),
                'last_location_at' => DB::raw('last_seen_at'),
            ]);

        DB::table('technicians')
            ->where('available', true)
            ->where('availability_status', 'OFFLINE')
            ->update(['availability_status' => 'ONLINE']);

        DB::table('technicians')
            ->where('registration_review_status', 'approved')
            ->where('verification_status', 'PENDING')
            ->update(['verification_status' => 'APPROVED']);

        DB::table('technicians')
            ->where('average_rating', 0)
            ->update(['average_rating' => DB::raw('rating')]);
    }

    private function expandServiceRequestsTable(): void
    {
        if (! Schema::hasTable('service_requests')) {
            return;
        }

        $this->makeTechnicianNullable();

        Schema::table('service_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('service_requests', 'request_number')) {
                $table->string('request_number', 32)->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('service_requests', 'service_id')) {
                $table->foreignId('service_id')->nullable()->after('technician_id')->constrained('services')->nullOnDelete();
            }
            if (! Schema::hasColumn('service_requests', 'category_id')) {
                $table->foreignId('category_id')->nullable()->after('service_id')->constrained('service_categories')->nullOnDelete();
            }
            if (! Schema::hasColumn('service_requests', 'title')) {
                $table->string('title')->nullable()->after('category_id');
            }
            if (! Schema::hasColumn('service_requests', 'address')) {
                $table->string('address')->nullable()->after('client_longitude');
            }
            if (! Schema::hasColumn('service_requests', 'country')) {
                $table->string('country', 80)->default('Tanzania')->after('address');
            }
            if (! Schema::hasColumn('service_requests', 'region')) {
                $table->string('region', 120)->nullable()->after('country');
            }
            if (! Schema::hasColumn('service_requests', 'district')) {
                $table->string('district', 120)->nullable()->after('region');
            }
            if (! Schema::hasColumn('service_requests', 'ward')) {
                $table->string('ward', 120)->nullable()->after('district');
            }
            if (! Schema::hasColumn('service_requests', 'landmark')) {
                $table->string('landmark')->nullable()->after('ward');
            }
            if (! Schema::hasColumn('service_requests', 'preferred_date')) {
                $table->date('preferred_date')->nullable()->after('landmark');
            }
            if (! Schema::hasColumn('service_requests', 'preferred_time')) {
                $table->time('preferred_time')->nullable()->after('preferred_date');
            }
            if (! Schema::hasColumn('service_requests', 'urgency')) {
                $table->string('urgency', 32)->default('NORMAL')->index()->after('preferred_time');
            }
            if (! Schema::hasColumn('service_requests', 'budget_min')) {
                $table->unsignedInteger('budget_min')->nullable()->after('urgency');
            }
            if (! Schema::hasColumn('service_requests', 'budget_max')) {
                $table->unsignedInteger('budget_max')->nullable()->after('budget_min');
            }
            if (! Schema::hasColumn('service_requests', 'assigned_fundi_id')) {
                $table->foreignId('assigned_fundi_id')->nullable()->after('budget_max')->constrained('technicians')->nullOnDelete();
            }
            if (! Schema::hasColumn('service_requests', 'confirmed_at')) {
                $table->timestamp('confirmed_at')->nullable()->after('completed_at');
            }
            if (! Schema::hasColumn('service_requests', 'on_the_way_at')) {
                $table->timestamp('on_the_way_at')->nullable()->after('confirmed_at');
            }
            if (! Schema::hasColumn('service_requests', 'arrived_at')) {
                $table->timestamp('arrived_at')->nullable()->after('on_the_way_at');
            }
            if (! Schema::hasColumn('service_requests', 'started_at')) {
                $table->timestamp('started_at')->nullable()->after('arrived_at');
            }
            if (! Schema::hasColumn('service_requests', 'fundi_completed_at')) {
                $table->timestamp('fundi_completed_at')->nullable()->after('started_at');
            }
            if (! Schema::hasColumn('service_requests', 'customer_confirmed_at')) {
                $table->timestamp('customer_confirmed_at')->nullable()->after('fundi_completed_at');
            }
            if (! Schema::hasColumn('service_requests', 'cancelled_by')) {
                $table->string('cancelled_by', 40)->nullable()->after('customer_confirmed_at');
            }
            if (! Schema::hasColumn('service_requests', 'cancellation_reason')) {
                $table->text('cancellation_reason')->nullable()->after('cancelled_by');
            }
            if (! Schema::hasColumn('service_requests', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('cancellation_reason');
            }
            if (! Schema::hasColumn('service_requests', 'expired_at')) {
                $table->timestamp('expired_at')->nullable()->after('cancelled_at');
            }
        });
    }

    private function makeTechnicianNullable(): void
    {
        try {
            Schema::table('service_requests', function (Blueprint $table): void {
                $table->dropForeign(['technician_id']);
            });
        } catch (Throwable) {
            //
        }

        try {
            Schema::table('service_requests', function (Blueprint $table): void {
                $table->foreignId('technician_id')->nullable()->change();
            });
        } catch (Throwable) {
            //
        }

        try {
            Schema::table('service_requests', function (Blueprint $table): void {
                $table->foreign('technician_id')->references('id')->on('technicians')->nullOnDelete();
            });
        } catch (Throwable) {
            //
        }
    }
};
