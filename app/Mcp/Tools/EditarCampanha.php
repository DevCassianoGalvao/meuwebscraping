<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\LeadView;
use App\Mcp\Tool;
use App\Repositories\CampaignRepository;
use App\Services\Campaigns;

final class EditarCampanha extends Tool
{
    public const NAME = 'editar_campanha';
    public const GROUP = 'campanhas';
    public const WRITES = true;
    public const DESCRIPTION = 'Edita uma campanha. Envie só o que muda.';

    public function properties(): array
    {
        return [
            'id' => self::int('ID da campanha'),
            'nome' => self::str('Nome da campanha'),
            'termos' => self::list('Termos de busca, ex.: dentista, clínica odontológica'),
            'cidade' => self::str('Cidade'),
            'uf' => self::str('Sigla do estado'),
            'bairros' => self::list('Bairros para a busca fatiada'),
            'playbook_id' => self::int('Playbook preferido; 0 = automático', 0),
            'sem_site' => self::bool('Só sem site ou com site fraco'),
            'so_celular' => self::bool('Só com celular'),
            'min_avaliacoes' => self::int('Mínimo de avaliações', 0),
            'excluir' => self::list('Nomes a excluir (redes e franquias)'),
            'nota_minima' => self::int('Score mínimo para entrar na fila', 0, 100),
            'leads_por_dia' => self::int('Leads por dia', 1, 120),
            'dias' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5], 'description' => 'Dias úteis: 1 = segunda'],
            'fontes' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['maps', 'instagram_busca', 'instagram', 'pagespeed', 'tiktok', 'anuncios', 'cnpj']], 'description' => 'maps = Google Maps; instagram_busca = procurar perfis; instagram = ler o perfil dos leads; pagespeed = medir o site; opcionais: tiktok, anuncios (Biblioteca da Meta), cnpj (empresas novas, exige cnae)'],
            'cnae' => self::str('CNAE ou prefixo para o radar de CNPJ, ex.: 8630'),
            'instagram_so_cidade' => self::bool('Na busca do Instagram, só perfis que citam a cidade ou um bairro'),
        ];
    }

    public function required(): array
    {
        return ['id'];
    }

    public function run(array $args): array
    {
        $id = (int) $args['id'];
        $current = $this->c->get(CampaignRepository::class)->find($id) ?? $this->notFound('Campanha');
        $this->c->get(Campaigns::class)->save(LeadView::campaignInput($args, $current), $id);

        return ["Campanha {$id} atualizada.", ['id' => $id]];
    }
}
