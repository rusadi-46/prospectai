<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->softDeletes();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->string('attachment_mime', 120)->nullable();
            $table->unsignedBigInteger('attachment_size')->nullable();
        });

        // Existing duplicates: keep the newest open draft per lead, soft-delete (recoverable) the older ones.
        DB::statement("
            UPDATE proposals SET deleted_at = NOW()
            WHERE status = 'draft' AND deleted_at IS NULL
              AND id NOT IN (SELECT MAX(id) FROM proposals WHERE status = 'draft' AND deleted_at IS NULL GROUP BY lead_id)
        ");
        // At most ONE open draft per lead, enforced by the database so a double-click or a race cannot create a second.
        DB::statement("CREATE UNIQUE INDEX proposals_one_open_draft_per_lead ON proposals (lead_id) WHERE status = 'draft' AND deleted_at IS NULL");

        // Same protection for outreach: one pending (draft/approved) email per proposal + recipient.
        DB::statement("
            DELETE FROM outreach_messages a USING outreach_messages b
            WHERE a.status = 'draft' AND b.status = 'draft' AND a.id < b.id
              AND a.proposal_id IS NOT DISTINCT FROM b.proposal_id AND lower(a.recipient_email) = lower(b.recipient_email)
        ");
        DB::statement("CREATE UNIQUE INDEX outreach_one_pending_per_recipient ON outreach_messages (proposal_id, lower(recipient_email)) WHERE status IN ('draft','approved') AND proposal_id IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS outreach_one_pending_per_recipient');
        DB::statement('DROP INDEX IF EXISTS proposals_one_open_draft_per_lead');
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['attachment_path', 'attachment_name', 'attachment_mime', 'attachment_size']);
        });
    }
};
