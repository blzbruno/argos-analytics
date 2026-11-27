<?php

namespace App\Models\Tracking;

/**
 * Monta links do dashboard do Microsoft Clarity já filtrados por CustomUserId e/ou
 * CustomSessionId (`?CustomUserId=is;VALOR&CustomSessionId=is;VALOR`, sintaxe confirmada
 * a partir de um link real exportado da própria UI do Clarity).
 *
 * O Clarity faz o hash do valor no momento em que o filtro é aplicado (seja pela UI ou
 * pela URL) e casa com o hash já armazenado — por isso o valor aqui precisa ser exatamente
 * o texto cru que o SDK (App\Models\Tracking\SnippetApi) passou pro `window.clarity('identify',
 * customId, customSessionId, ...)`: o e-mail (pessoa identificada) ou o anonymous_id
 * (visitante anônimo) como customId, e App\Models\Tracking\EventsApi::getLastClaritySessionId()
 * como customSessionId.
 *
 * PHP version 8.3
 */
class ClarityLinkBuilder
{
    /**
     * @param string $clarityProjectId
     * @param string|null $customUserId - e-mail ou anonymous_id, o mesmo valor cru passado ao identify()
     * @param string|null $customSessionId - opcional, estreita o filtro a uma sessão específica
     * @return string|null - null se não houver customUserId (nada pra filtrar)
     */
    public static function build(string $clarityProjectId, ?string $customUserId, ?string $customSessionId = null): ?string
    {
        if (empty($customUserId)) {
            return null;
        }

        $url = "https://clarity.microsoft.com/projects/view/{$clarityProjectId}/impressions"
            . "?CustomUserId=" . rawurlencode('is;' . $customUserId);

        if (!empty($customSessionId)) {
            $url .= "&CustomSessionId=" . rawurlencode('is;' . $customSessionId);
        }

        return $url;
    }
}
