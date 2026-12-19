<?php

namespace App\Domains\Culture\Support;

/** Listas do currículo cultural (formação, prêmios e trajetória). */
final class ResumeCatalog
{
    public const CREDENTIAL_TYPES = [
        'diploma' => 'Diploma',                       // técnico, graduação, pós
        'certificate' => 'Certificado',
        'course' => 'Curso / oficina',
        'award' => 'Prêmio',
        'recognition' => 'Reconhecimento / título',   // ex.: Mestre da Cultura, Ponto de Cultura, título honorífico
        'grant' => 'Edital / fomento conquistado',
    ];

    /** Seções do perfil, na ordem em que aparecem. */
    public const SECTIONS = [
        'formacao' => ['label' => 'Formação acadêmica', 'types' => ['diploma']],
        'certificados' => ['label' => 'Cursos e certificados', 'types' => ['certificate', 'course']],
        'premios' => ['label' => 'Prêmios e reconhecimentos', 'types' => ['award', 'recognition']],
        'editais' => ['label' => 'Editais e fomentos conquistados', 'types' => ['grant']],
    ];

    public const DIPLOMA_LEVELS = ['Ensino médio', 'Técnico', 'Tecnólogo', 'Graduação', 'Licenciatura', 'Especialização', 'Mestrado', 'Doutorado', 'Outro'];

    public const ACTIVITY_KINDS = [
        'show' => 'Show / apresentação', 'tour' => 'Turnê / circulação', 'exhibition' => 'Exposição / mostra', 'festival' => 'Festival / feira',
        'project' => 'Projeto cultural', 'workshop' => 'Oficina / aula ministrada', 'residency' => 'Residência artística', 'recording' => 'Gravação / lançamento',
        'publication' => 'Publicação', 'production' => 'Produção / curadoria', 'job' => 'Trabalho / cargo', 'collective' => 'Grupo / coletivo', 'volunteer' => 'Ação voluntária / social', 'other' => 'Outra atividade',
    ];

    public const MAX_CREDENTIALS = 80;

    public const MAX_ACTIVITIES = 120;
}
