<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The library becomes Bible verses and texts, each verse or card on its own
 * schedule, and Claude grades recitations (spec v2.0):
 *
 * - Built-in creeds and catechisms become ordinary texts, with their words copied in.
 * - Passages and collections go. Their verses and cards keep their schedules
 *   and history; a passage's own schedule and whole-run attempts are dropped.
 * - Nothing is archived any more. Archived items come back, except cards a
 *   text edit retired, which keep their history out of sight.
 * - Strictness goes, and attempts keep Claude's notes instead of word diffs.
 *   What was said is kept for each old attempt, from its word diffs.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->copyBuiltInWords();
        $this->restoreArchived();
        $this->keepWhatWasSaid();

        DB::table('attempts')->where('attemptable_type', 'passage')->delete();
        DB::table('review_states')->where('reviewable_type', 'passage')->delete();
        // Sessions last a day at most, and none can be finished after this.
        DB::table('recitation_sessions')->delete();

        Schema::dropIfExists('passage_unit');
        Schema::dropIfExists('collection_items');

        Schema::table('recitation_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('passage_id');
            $table->dropConstrainedForeignId('collection_id');
            $table->dropColumn('strictness');
            // Kept until graded, so a retry after grading fails doesn't transcribe again.
            $table->text('transcript')->nullable()->after('answers');
        });

        Schema::dropIfExists('passages');
        Schema::dropIfExists('collections');

        Schema::table('attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_attempt_id');
            $table->dropColumn(['strictness', 'errors', 'target_words', 'word_diffs', 'meaning']);
            $table->string('summary')->nullable()->after('target_text');
            $table->json('notes')->nullable()->after('summary');
            $table->json('hinted')->nullable()->after('notes');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'built_in_text', 'item_number']);
            $table->dropColumn(['built_in_text', 'item_number']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'built_in_text']);
            $table->dropColumn(['built_in_text', 'archived_at']);
        });

        // Claude's score is gentler on anything that isn't a memory mistake, so
        // the old word-for-word default of 95% would be too strict.
        DB::table('users')->where('threshold', 95)->update(['threshold' => 85]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('strictness');
            $table->unsignedTinyInteger('threshold')->default(85)->change();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('This migration removes passages, collections and word diffs, so it can’t be reversed.');
    }

    private function copyBuiltInWords(): void
    {
        $texts = [];

        foreach (DB::table('units')->whereNotNull('built_in_text')->orderBy('id')->get() as $unit) {
            $texts[$unit->built_in_text] ??= $this->builtInItems((string) $unit->built_in_text);
            $item = $texts[$unit->built_in_text][(int) $unit->item_number - 1] ?? null;

            if ($item !== null) {
                DB::table('units')->where('id', $unit->id)->update([
                    'prompt' => $item['prompt'] ?? null,
                    'recitation_text' => $item['text'],
                ]);
            }
        }
    }

    /**
     * @return list<array{prompt: string|null, text: string}>
     */
    private function builtInItems(string $slug): array
    {
        $path = resource_path("data/texts/{$slug}.json");

        return is_file($path) ? json_decode((string) file_get_contents($path), true)['items'] : [];
    }

    private function restoreArchived(): void
    {
        foreach (DB::table('documents')->whereNotNull('archived_at')->get() as $document) {
            DB::table('units')
                ->whereIn('section_id', DB::table('sections')->where('document_id', $document->id)->select('id'))
                ->where('archived_at', $document->archived_at)
                ->update(['archived_at' => null]);
        }

        // Verses are archived only by the user; cards may have been retired by an edit.
        DB::table('units')->whereNull('section_id')->update(['archived_at' => null]);
    }

    private function keepWhatWasSaid(): void
    {
        foreach (DB::table('attempts')->where('attemptable_type', 'unit')->whereNull('transcript')->get(['id', 'word_diffs']) as $attempt) {
            $said = [];

            foreach (json_decode((string) $attempt->word_diffs, true) ?: [] as $diff) {
                if (is_string($diff['spoken'] ?? null) && $diff['spoken'] !== '') {
                    $said[] = $diff['spoken'];
                }
            }

            DB::table('attempts')->where('id', $attempt->id)->update(['transcript' => implode(' ', $said)]);
        }
    }
};
