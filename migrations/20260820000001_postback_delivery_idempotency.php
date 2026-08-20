<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class PostbackDeliveryIdempotency extends AbstractMigration
{
    public function up(): void
    {
        $this->execute('ALTER TABLE core.postback_deliveries ADD COLUMN event_key text');
        $this->execute("UPDATE core.postback_deliveries SET event_key = 'legacy:' || id::text");
        $this->execute('ALTER TABLE core.postback_deliveries ALTER COLUMN event_key SET NOT NULL');
        $this->execute('CREATE UNIQUE INDEX uq_postback_deliveries_event_key ON core.postback_deliveries (event_key)');
    }

    public function down(): void
    {
        $this->execute('DROP INDEX IF EXISTS core.uq_postback_deliveries_event_key');
        $this->execute('ALTER TABLE core.postback_deliveries DROP COLUMN IF EXISTS event_key');
    }
}
