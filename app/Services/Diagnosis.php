<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Link;
use App\Support\Phone;
use DateTimeImmutable;

/**
 * Regras sem IA. Cada sinal carrega o fato que o provou; sem dado que prove, não há sinal
 * (a mensagem vai citar esses fatos).
 */
final class Diagnosis
{
    /** @param array<string,mixed> $rules config/diagnosis.php com os ajustes de Configurações */
    public function __construct(
        private readonly array $rules,
        private readonly Link $links,
    ) {
    }

    /**
     * @param array<string,mixed> $company linha de companies
     * @param array<string,mixed>|null $site resultado de WebsiteContacts, se já visitado
     * @param array<string, array<string,mixed>> $social perfis por rede
     * @return list<array{codigo:string, pontos:int, evidencia:string}>
     */
    public function run(array $company, ?array $site, array $social, int $mapsUnits, DateTimeImmutable $today): array
    {
        $limits = $this->rules['limiares'];
        $found = [];
        $add = function (string $code, string $evidence) use (&$found): void {
            $points = (int) ($this->rules['pesos'][$code] ?? 0);
            if ($points > 0) {
                $found[] = ['codigo' => $code, 'pontos' => $points, 'evidencia' => mb_substr($evidence, 0, 500)];
            }
        };

        $website = (string) ($company['website'] ?? '');
        $instagram = $social['instagram'] ?? null;
        $bioLink = (string) ($instagram['bio_link'] ?? '');
        $ownSite = $website !== '' && !$this->links->isSocial($website);
        $fromMaps = $company['place_id'] !== null;

        // Perfil lido de verdade (e não só uma tentativa que falhou).
        $profileRead = ($instagram !== null && ($instagram['seguidores'] ?? null) !== null)
            || (($social['tiktok']['seguidores'] ?? null) !== null);
        $noOwnLink = $bioLink === '' || $this->links->isSocial($bioLink);
        if ($website === '' && $noOwnLink && ($fromMaps || $profileRead)) {
            $evidence = $fromMaps ? 'Perfil no Google Maps sem site cadastrado'
                : ($instagram !== null ? 'Perfil do Instagram sem link para um site' : 'Perfil do TikTok sem link para um site');
            $add('sem_site', $evidence . ($bioLink !== '' ? "; bio do Instagram leva a {$bioLink}" : ''));
        }
        if ($website !== '' && !$ownSite) {
            $add('site_e_rede_social', ($fromMaps ? 'O site cadastrado no Google leva a ' : 'O link da bio do Instagram leva a ') . Link::host($website));
        }

        $tiktok = $social['tiktok'] ?? null;
        if ($tiktok !== null && !empty($tiktok['is_seller'])) {
            $link = (string) ($tiktok['bio_link'] ?? '');
            if ($link === '' || $this->links->isSocial($link)) {
                $add('vendedor_tiktok_sem_site', $link === '' ? 'Vende no TikTok e a bio não tem link' : 'Vende no TikTok e a bio leva a ' . Link::host($link));
            }
        }

        if (!empty($company['data_abertura'])) {
            $days = (int) (new DateTimeImmutable($company['data_abertura']))->diff($today->setTime(0, 0))->format('%r%a');
            if ($days >= 0 && $days <= $limits['empresa_nova_dias']) {
                $add('empresa_nova', "CNPJ aberto há {$days} dias");
            }
        }

        // Só afirma algo sobre o site que foi de fato visitado.
        $checked = $ownSite && ($site['tipo'] ?? '') === 'site' && !empty($site['alcancado']);
        if ($checked) {
            $problems = [];
            if ($site['https'] === false) {
                $problems[] = 'abre sem HTTPS';
            }
            if ($site['viewport'] === false) {
                $problems[] = 'não é adaptado para celular (sem meta viewport)';
            }
            if (isset($site['pagespeed_mobile']) && $site['pagespeed_mobile'] < $limits['pagespeed_mobile_minimo']) {
                $problems[] = "nota {$site['pagespeed_mobile']} no PageSpeed mobile";
            }
            if (!empty($site['copyright']) && (int) $today->format('Y') - $site['copyright'] >= $limits['copyright_antigo_anos']) {
                $problems[] = "rodapé com copyright de {$site['copyright']}";
            }
            if ($problems !== []) {
                $add('site_fraco', 'O site ' . implode('; ', $problems));
            }
            if (empty($site['tem_whatsapp'])) {
                $add('sem_botao_whatsapp', 'Nenhum link de WhatsApp nas ' . count($site['paginas']) . ' página(s) visitada(s) do site');
            }
        }

        if (!empty($instagram['ultimo_post_em'])) {
            $days = (int) (new DateTimeImmutable($instagram['ultimo_post_em']))->diff($today)->format('%r%a');
            if ($days > $limits['instagram_parado_dias']) {
                $add('instagram_parado', "Último post no Instagram há {$days} dias");
            }
        }

        $reasons = [];
        if ($mapsUnits > 1) {
            $reasons[] = "{$mapsUnits} unidades no Google Maps";
        }
        if (in_array(mb_strtoupper((string) ($company['porte'] ?? '')), ['EPP', 'DEMAIS', 'MÉDIO', 'GRANDE'], true)) {
            $reasons[] = 'porte ' . $company['porte'] . ' no cadastro do CNPJ';
        }
        $division = (int) substr((string) ($company['cnae'] ?? ''), 0, 2);
        foreach ($this->rules['cnae_b2b'] as [$from, $to]) {
            if ($division >= $from && $division <= $to) {
                $reasons[] = "CNAE {$company['cnae']} (operação B2B)";
                break;
            }
        }
        if ($reasons !== []) {
            $add('operacao_complexa', implode('; ', $reasons));
        }

        // Com site próprio que não abriu, não dá para saber se há Instagram.
        $searched = !$ownSite || !empty($site['alcancado']);
        if (empty($company['instagram']) && $instagram === null && $searched && $fromMaps) {
            $add('sem_instagram', $ownSite ? 'Nenhum Instagram no Google Maps nem no site' : 'Nenhum Instagram encontrado no Google Maps');
        }

        $reviews = $company['avaliacoes'] === null ? null : (int) $company['avaliacoes'];
        $rating = $company['nota'] === null ? null : (float) $company['nota'];
        $reputation = [];
        if ($rating !== null && $rating < $limits['nota_minima']) {
            $reputation[] = 'nota ' . number_format($rating, 1, ',', '') . ' no Google';
        }
        if ($reviews !== null && $reviews < $limits['avaliacoes_minimas']) {
            $reputation[] = $reviews === 1 ? 'só 1 avaliação' : "só {$reviews} avaliações";
        }
        if ($reputation !== []) {
            $add('reputacao_baixa', ucfirst(implode(' e ', $reputation)));
        }

        // "Atendimento só por WhatsApp": celular como canal e nenhum site próprio.
        $mobile = Phone::isMobile($company['telefone_celular'] ?? null);
        if ($reviews !== null && $reviews > $limits['alto_volume_avaliacoes'] && !$ownSite && $mobile) {
            $add('alto_volume_atendimento', "{$reviews} avaliações no Google, sem site próprio e atendimento pelo celular");
        }

        return $found;
    }
}
