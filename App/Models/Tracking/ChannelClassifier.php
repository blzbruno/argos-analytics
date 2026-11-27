<?php

namespace App\Models\Tracking;

/**
 * Classificação de canal de aquisição e dispositivo a partir do contexto capturado pelo
 * SDK (App\Models\Tracking\SnippetApi::coletarContextoAquisicao — utms/click ids/referrer/
 * device/so/navegador). Extraído de FunnelStatsApi (que só tinha isso privado) pra ser
 * reaproveitado também por App\Models\Tracking\VisitorsWithoutFunnelApi — mesmo critério
 * de classificação em todos os lugares, sem duplicar a lógica.
 *
 * PHP version 8.3
 */
class ChannelClassifier
{
    /**
     * Click IDs de plataformas de ads que, sozinhos, já bastam pra classificar o canal como
     * pago — cada um só existe quando o clique veio de um anúncio real daquela plataforma (o
     * próprio Ads Manager/Google Ads anexa o parâmetro na URL de destino), diferente de
     * utm_source que o anunciante digita manualmente e pode esquecer/errar. gbraid/wbraid
     * (Google Ads via iOS/ATT) e dclid (Google Display & Video 360, legado) entram no mesmo
     * grupo "Google Ads" pra não fragmentar o relatório em canais quase idênticos.
     */
    private const CLICK_IDS_CONFIAVEIS = [
        'gclid' => 'Google Ads',
        'gbraid' => 'Google Ads',
        'wbraid' => 'Google Ads',
        'dclid' => 'Google Ads',
        'msclkid' => 'Microsoft Ads',
        'ttclid' => 'TikTok Ads',
        'twclid' => 'X Ads',
        'li_fat_id' => 'LinkedIn Ads',
        'epik' => 'Pinterest Ads',
        'sccid' => 'Snapchat Ads',
    ];

    /** Sinais de utm_medium que indicam mídia paga, usados como reforço pro fbclid. */
    private const SINAIS_UTM_MEDIUM_PAGO = '/\b(cpc|ppc|paid|ads|cpm)\b/i';

    /**
     * Canal de aquisição a partir do contexto de primeiro toque. Ordem de precedência:
     * 1) click id confiável (ver CLICK_IDS_CONFIAVEIS) — presença sozinha já classifica
     *    como "<Plataforma> Ads", com prioridade até sobre utm_source explícito (um clique
     *    real em anúncio não deve virar "Direto"/"Busca orgânica" só porque o anunciante
     *    não setou utm_source);
     * 2) fbclid + reforço de utm (utm_medium com sinal de pago, ou utm_source citando
     *    facebook/instagram/meta/fb) — fbclid sozinho NÃO é confiável (aparece também em
     *    compartilhamento orgânico do Facebook/Instagram), então só conta com reforço;
     * 3) utm_source explícito (ucfirst, comportamento já existente, não alterado);
     * 4) domínio do referrer (redes sociais / busca orgânica / outros, não alterado);
     * 5) 'Direto' quando não há referrer.
     * @param array $ctx - properties decodificadas do primeiro pageview do ator/sessão
     *   (utm_source, utm_medium, referrer, click ids — ver
     *   App\Models\Tracking\SnippetApi::coletarContextoAquisicao)
     * @return string
     */
    public static function classifyChannel(array $ctx): string
    {
        foreach (self::CLICK_IDS_CONFIAVEIS as $param => $plataforma) {
            if (!empty($ctx[$param])) {
                return $plataforma;
            }
        }

        if (self::fbclidComReforcoDePago($ctx)) {
            return 'Meta Ads';
        }

        if (!empty($ctx['utm_source'])) {
            return ucfirst($ctx['utm_source']);
        }

        $referrer = $ctx['referrer'] ?? null;
        if (empty($referrer)) {
            return 'Direto';
        }

        $host = parse_url($referrer, PHP_URL_HOST) ?: '';
        $host = preg_replace('/^www\./', '', $host);
        if ($host === '') {
            return 'Outros';
        }

        $redesSociais = ['facebook.com', 'instagram.com', 'tiktok.com', 'twitter.com', 'x.com', 'linkedin.com', 'pinterest.com'];
        foreach ($redesSociais as $r) {
            if (str_contains($host, $r)) {
                return 'Redes sociais';
            }
        }

        $buscadores = ['google.', 'bing.', 'yahoo.', 'duckduckgo.'];
        foreach ($buscadores as $b) {
            if (str_contains($host, $b)) {
                return 'Busca orgânica';
            }
        }

        return $host;
    }

    /**
     * fbclid aparece tanto em cliques de anúncio do Meta quanto em qualquer compartilhamento
     * orgânico de link no Facebook/Instagram (o próprio app injeta o parâmetro ao encurtar/
     * redirecionar links, mesmo em post orgânico) — por isso não é confiável sozinho. Só
     * fecha como "Meta Ads" quando vem acompanhado de outro sinal de mídia paga.
     * @param array $ctx
     * @return bool
     */
    private static function fbclidComReforcoDePago(array $ctx): bool
    {
        if (empty($ctx['fbclid'])) {
            return false;
        }

        $medium = strtolower((string) ($ctx['utm_medium'] ?? ''));
        if ($medium !== '' && preg_match(self::SINAIS_UTM_MEDIUM_PAGO, $medium)) {
            return true;
        }

        $source = strtolower((string) ($ctx['utm_source'] ?? ''));
        if ($source !== '') {
            foreach (['facebook', 'instagram', 'meta', 'fb'] as $sinal) {
                if (str_contains($source, $sinal)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Rótulo legível de dispositivo. Usa so+navegador (capturados pelo SDK) quando
     * disponíveis, ex. "Android · Chrome" / "iPhone · Safari" / "Windows · Edge". Eventos
     * gravados antes dessa granularidade existir só têm o `device` grosso
     * (desktop/mobile/tablet) ou nada — caem no fallback capitalizado / 'Desconhecido'.
     * @param array $ctx - properties decodificadas de um pageview (so/navegador/device)
     * @return string
     */
    public static function classifyDevice(array $ctx): string
    {
        if (!empty($ctx['so']) && !empty($ctx['navegador'])) {
            return $ctx['so'] . ' · ' . $ctx['navegador'];
        }

        $mapaDevice = ['desktop' => 'Desktop', 'mobile' => 'Mobile', 'tablet' => 'Tablet'];
        return $mapaDevice[$ctx['device'] ?? ''] ?? 'Desconhecido';
    }
}
