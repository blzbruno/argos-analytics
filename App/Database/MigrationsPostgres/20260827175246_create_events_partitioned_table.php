<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Tabela `events` (Postgres) — log append-only de eventos do sistema de tracking,
 * particionado por mês em `created`. A chave primária precisa incluir a coluna de
 * particionamento (id, created) — exigência nativa do Postgres para PARTITION BY RANGE.
 *
 * Partições futuras são criadas de forma idempotente por App\Models\Tracking\EventsApi::ensureNextPartition(),
 * chamada mensalmente pela rota pública /cronTrackingPartitions (App\Controllers\Cron).
 */
final class CreateEventsPartitionedTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE events (
                id BIGSERIAL,
                project_id INTEGER NOT NULL,
                tracking_user_id INTEGER NULL,
                anonymous_id VARCHAR(64) NOT NULL,
                event_name VARCHAR(150) NOT NULL,
                properties JSONB NULL,
                origin VARCHAR(32) NULL,
                created TIMESTAMP NOT NULL DEFAULT now(),
                modified TIMESTAMP NULL,
                PRIMARY KEY (id, created)
            ) PARTITION BY RANGE (created)
        ");

        $this->execute("CREATE INDEX idx_events_project_event_created ON events (project_id, event_name, created)");
        $this->execute("CREATE INDEX idx_events_project_actor ON events (project_id, tracking_user_id, anonymous_id)");
        $this->execute("CREATE INDEX idx_events_properties_gin ON events USING GIN (properties)");

        // Partições iniciais: mês anterior, atual e seguinte (criadas a partir de 2026-08-27).
        $this->execute("CREATE TABLE events_y2026m07 PARTITION OF events FOR VALUES FROM ('2026-07-01') TO ('2026-08-01')");
        $this->execute("CREATE TABLE events_y2026m08 PARTITION OF events FOR VALUES FROM ('2026-08-01') TO ('2026-09-01')");
        $this->execute("CREATE TABLE events_y2026m09 PARTITION OF events FOR VALUES FROM ('2026-09-01') TO ('2026-10-01')");
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS events CASCADE");
    }
}
