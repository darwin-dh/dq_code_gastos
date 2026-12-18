<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Empresas: taxpayer records from the SRI register (public data, one row per RUC).
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('ruc', 13)->unique();
            $table->string('name');
            $table->string('status', 40)->nullable();
            $table->string('type', 80)->nullable();
            $table->string('regime', 80)->nullable();
            $table->string('category', 80)->nullable();
            $table->text('activity')->nullable();
            $table->boolean('keeps_accounting')->nullable();
            $table->boolean('withholding_agent')->nullable();
            $table->boolean('special_taxpayer')->nullable();
            $table->string('started_at', 20)->nullable();
            $table->json('establishments')->nullable();
            $table->timestamp('consulted_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('email')->constrained()->nullOnDelete();
        });

        // Move RUCs registered before this table existed.
        foreach (DB::table('users')->whereNotNull('ruc')->get(['id', 'ruc', 'ruc_data']) as $user) {
            $data = json_decode((string) $user->ruc_data, true) ?: [];
            $companyId = DB::table('companies')->where('ruc', $user->ruc)->value('id')
                ?? DB::table('companies')->insertGetId([
                    'ruc' => $user->ruc,
                    'name' => $data['name'] ?? $user->ruc,
                    'status' => $data['status'] ?? null,
                    'type' => $data['type'] ?? null,
                    'regime' => $data['regime'] ?? null,
                    'category' => $data['category'] ?? null,
                    'activity' => $data['activity'] ?? null,
                    'keeps_accounting' => $data['keeps_accounting'] ?? null,
                    'withholding_agent' => $data['withholding_agent'] ?? null,
                    'special_taxpayer' => $data['special_taxpayer'] ?? null,
                    'started_at' => $data['started_at'] ?? null,
                    'establishments' => json_encode($data['establishments'] ?? []),
                    'consulted_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            DB::table('users')->where('id', $user->id)->update(['company_id' => $companyId]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ruc', 'ruc_data']);
        });

        // Proveedores / clientes taken from the invoices of each user.
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('identification', 20);
            $table->string('identification_type', 2)->nullable();
            $table->string('name');
            $table->string('trade_name')->nullable();
            $table->string('address')->nullable();
            $table->boolean('is_supplier')->default(false);
            $table->boolean('is_customer')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'identification']);
        });

        // Comprobantes: header of each consulted document plus its authorized XML.
        Schema::create('electronic_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            // Deleting an expense keeps its invoice, just unlinked.
            $table->foreignId('expense_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('access_key', 49);
            $table->string('document_type', 2);
            $table->string('number', 17);
            $table->date('issue_date')->nullable();
            $table->string('authorization_number', 49);
            $table->string('authorized_at', 40)->nullable();
            $table->string('environment', 20)->nullable();
            $table->string('issuer_ruc', 13);
            $table->string('issuer_name');
            $table->string('buyer_identification', 20)->nullable();
            $table->string('buyer_name')->nullable();
            $table->unsignedBigInteger('subtotal_cents')->default(0);
            $table->unsignedBigInteger('discount_cents')->default(0);
            $table->unsignedBigInteger('tax_cents')->default(0);
            $table->unsignedBigInteger('tip_cents')->default(0);
            $table->unsignedBigInteger('total_cents')->default(0);
            $table->longText('xml');
            $table->timestamps();

            $table->unique(['user_id', 'access_key']);
            $table->index(['user_id', 'issue_date']);
        });

        // Detalle: one row per invoice line.
        Schema::create('electronic_document_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('electronic_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('code', 50)->nullable();
            $table->string('auxiliary_code', 50)->nullable();
            $table->text('description');
            $table->decimal('quantity', 18, 6);
            $table->decimal('unit_price', 18, 6);
            $table->unsignedBigInteger('discount_cents')->default(0);
            $table->unsignedBigInteger('subtotal_cents')->default(0);
            $table->json('taxes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('electronic_document_items');
        Schema::dropIfExists('electronic_documents');
        Schema::dropIfExists('partners');

        Schema::table('users', function (Blueprint $table) {
            $table->string('ruc', 13)->nullable()->after('email');
            $table->json('ruc_data')->nullable()->after('ruc');
        });

        foreach (DB::table('users')->whereNotNull('company_id')->get(['id', 'company_id']) as $user) {
            $company = DB::table('companies')->where('id', $user->company_id)->first(['ruc', 'name']);
            DB::table('users')->where('id', $user->id)->update([
                'ruc' => $company?->ruc,
                'ruc_data' => $company ? json_encode(['ruc' => $company->ruc, 'name' => $company->name]) : null,
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });

        Schema::dropIfExists('companies');
    }
};
