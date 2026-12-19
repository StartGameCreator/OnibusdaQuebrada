<?php

namespace App\Domains\RealEstate\Support;

/** Listas fechadas do portal de imóveis (rótulos em português para a interface). */
final class Catalog
{
    public const PURPOSES = ['sale' => 'Venda', 'rent' => 'Aluguel'];

    public const TYPES = [
        'apartment' => 'Apartamento', 'house' => 'Casa', 'condo_house' => 'Casa em condomínio', 'kitnet' => 'Kitnet / Studio',
        'room' => 'Quarto', 'land' => 'Lote / Terreno', 'commercial' => 'Comercial', 'farm' => 'Chácara',
    ];

    public const AMENITIES = [
        'pool' => 'Piscina', 'gym' => 'Academia', 'barbecue' => 'Churrasqueira', 'party_room' => 'Salão de festas', 'playground' => 'Playground',
        'concierge' => 'Portaria 24h', 'elevator' => 'Elevador', 'gated' => 'Condomínio fechado', 'balcony' => 'Varanda', 'garden' => 'Quintal / jardim',
        'service_area' => 'Área de serviço', 'closet' => 'Closet', 'air_conditioning' => 'Ar-condicionado', 'solar' => 'Energia solar',
        'near_bus' => 'Perto de ponto de ônibus', 'near_metro' => 'Perto do metrô', 'accessible' => 'Acessível',
    ];

    public const REPORT_REASONS = ['scam' => 'Golpe ou fraude', 'wrong_info' => 'Informação errada', 'unavailable' => 'Imóvel não está disponível', 'duplicate' => 'Anúncio repetido', 'offensive' => 'Conteúdo ofensivo', 'other' => 'Outro'];

    public const ADVERTISER_KINDS = ['owner' => 'Proprietário', 'broker' => 'Corretor', 'agency' => 'Imobiliária'];
}
