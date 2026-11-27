<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Adiciona funnel_id (nullable) à tabela particionada `events` — permite atribuir um evento
 * a um funil específico quando dois funis do mesmo projeto usam o mesmo event_name em fases
 * diferentes (App\Models\Tracking\SnippetApi::send() aceita um 4º argumento opcional no
 * argos('track', ...), repassado como `funnel_id` no payload de POST /e/ — ver
 * App\Models\Tracking\IngestApi::receive()). Sem esse argumento, o evento é atribuído ao
 * funil mais antigo do projeto (App\Models\Tracking\FunnelsApi::getFirstByProject()),
 * preservando o comportamento atual para projetos com um único funil.
 *
 * ADD COLUMN numa tabela particionada por RANGE se propaga automaticamente para todas as
 * partições existentes e futuras (as futuras herdam o schema do pai em
 * App\Models\Tracking\EventsApi::ensureNextPartition()) — nenhuma partição precisa ser
 * alterada individualmente.
 */
final class AddFunnelIdToEventsTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("ALTER TABLE events ADD COLUMN funnel_id BIGINT NULL");
        $this->execute("CREATE INDEX idx_events_funnel_created ON events (funnel_id, created)");
    }

    public function down(): void
    {
        $this->execute("DROP INDEX IF EXISTS idx_events_funnel_created");
        $this->execute("ALTER TABLE events DROP COLUMN IF EXISTS funnel_id");
    }
}
