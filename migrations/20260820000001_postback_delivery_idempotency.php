<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class PostbackDeliveryIdempotency extends AbstractMigration
{
    public function up(): void
    {
        // Counts the times this conversion's data actually changed. The outbox
        // names deliveries by it, so an unchanged retry repeats a name and is
        // dropped while a returning state gets a fresh one and still ships.
        $this->execute('ALTER TABLE core.conversions ADD COLUMN revision int NOT NULL DEFAULT 0');

        $this->execute('ALTER TABLE core.postback_deliveries ADD COLUMN event_key text');
        // Existing rows were already delivered under the old rules; give each a
        // unique name of its own so the index can go on without merging them.
        $this->execute("UPDATE core.postback_deliveries SET event_key = 'legacy:' || id::text");
        $this->execute('ALTER TABLE core.postback_deliveries ALTER COLUMN event_key SET NOT NULL');
        $this->execute('CREATE UNIQUE INDEX uq_postback_deliveries_event_key ON core.postback_deliveries (event_key)');
    }

    public function down(): void
    {
        $this->execute('DROP INDEX IF EXISTS core.uq_postback_deliveries_event_key');
        $this->execute('ALTER TABLE core.postback_deliveries DROP COLUMN IF EXISTS event_key');
        $this->execute('ALTER TABLE core.conversions DROP COLUMN IF EXISTS revision');
    }
}
