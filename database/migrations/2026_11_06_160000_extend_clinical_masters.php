<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('clinical_terms', function (Blueprint $table) {
            $table->integer('sort_order')->default(0);
            $table->string('category', 100)->nullable();
            $table->text('description')->nullable();
            $table->string('classification', 80)->nullable();
            $table->string('version', 40)->nullable();
            $table->string('code_identity', 64)->nullable()->unique();
            $table->index(['kind','is_active','sort_order']);
        });
        Schema::create('clinical_selections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')->constrained()->restrictOnDelete();
            $table->foreignId('clinical_term_id')->constrained('clinical_terms')->restrictOnDelete();
            $table->string('kind', 20);
            $table->json('snapshot');
            $table->text('finding')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->unique(['consultation_id','clinical_term_id']);
        });
        \Illuminate\Support\Facades\DB::table('clinical_notes')->orderBy('id')->chunkById(100, function ($notes) {
            foreach ($notes as $note) {
                $document = json_decode($note->document, true) ?? [];
                foreach (['symptom','physical_examination','diagnosis'] as $kind) {
                    foreach ($document[$kind] ?? [] as $selection) {
                        if (empty($selection['id']) || !\Illuminate\Support\Facades\DB::table('clinical_terms')
                            ->where('id',$selection['id'])->where('kind',$kind)->exists()) continue;
                        \Illuminate\Support\Facades\DB::table('clinical_selections')->insertOrIgnore([
                            'consultation_id'=>$note->consultation_id,'clinical_term_id'=>$selection['id'],'kind'=>$kind,
                            'snapshot'=>json_encode($selection),'finding'=>$selection['finding'] ?? null,'notes'=>$selection['notes'] ?? null,
                            'is_primary'=>$selection['primary'] ?? false,'created_at'=>$note->created_at,'updated_at'=>$note->updated_at,
                        ]);
                    }
                }
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Clinical master integration must be retained to preserve references.');
    }
};
