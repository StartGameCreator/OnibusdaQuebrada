# Manual administrativo (Fase 1)

## Perfis e acesso
| Perfil | O que faz no painel |
|---|---|
| Superadministrador | Tudo. Definido por `ONIBUS_SUPERADMIN_EMAIL` + login Google com esse e-mail. |
| Administrador regional | Empresas, vínculos, veículos, linhas, horários, painel. |
| Empresa de transporte / Gestor de frota | Só a própria empresa: aprovar vínculos, cadastrar/aprovar veículos, monitorar frota. |
| Fiscal de operação | Ver a frota da própria empresa. |

O painel fica em **/admin**. Todo acesso é verificado no servidor; empresas não enxergam dados umas das outras.

## Rotina
1. **Painel de controle** (`/admin`): abra pelo botão de engrenagem **Configurações Administrativas**, no menu que desliza da esquerda no Ônibus e nos sites (só aparece para quem é da equipe). a busca acha qualquer função pelo nome; o mosaico mostra os setores, e o número vermelho é o que está pendente em cada um. Toque no setor para ver as pendências e as funções dele. O menu lateral segue os mesmos setores. Cada pessoa vê só o que o seu perfil alcança.
2. **Empresas → Vínculos**: aprove motoristas/cobradores somente após conferir a identidade e a matrícula. Aprovar concede o papel correspondente; revogar retira.
3. **Veículos**: aprove veículos pedidos por motoristas (situação *Aguardando aprovação*). Placa duplicada é bloqueada automaticamente.
4. **Linhas**: cadastre manualmente apenas com **fonte oficial** (ex.: SEMOB-DF, ANTT, operadora). Toda linha entra *Aguardando validação*; valide depois de conferir com a fonte. Em **Sentidos e trajeto**, dentro da linha, cadastre a ida e a volta. O trajeto é gerado sozinho pelas viagens reais (pelo menos 3 pelo mesmo caminho); para corrigir, desenhe tocando no mapa, na ordem em que o ônibus passa. Mudar o trajeto de uma linha validada devolve a linha para *Aguardando validação*.

5. **Ocorrências** (administradores, moderadores e fiscais): **Oficializar** transforma um relato em informação oficial (vermelho no mapa); **Resolvida** e **Descartar** retiram o alerta. Quem relatou só é visível aqui, nunca para o público.
6. **Pontos de parada:** cadastrados em Terminais e pontos, com fonte oficial. Sem pontos cadastrados, a contagem de passageiros aguardando não aparece.

7. **Importar GTFS** (Painel → Importar GTFS ou `php artisan onibus:import-gtfs arquivo.zip --source=SEMOB-DF`): traz pontos, terminais, linhas, trajetos, sequência de paradas, calendários e horários. Tudo entra "aguardando validação". Reenviar o mesmo feed atualiza.
8. **Terminais e pontos:** cadastro manual tocando no mapa; aba "Sequência de paradas" define a ordem dos pontos de cada sentido.
9. **Horários das empresas:** `php artisan onibus:import-horarios` cadastra empresas, linhas, tarifas e horários da ANTT para o Entorno. A linha aparece ao passageiro com o aviso "aguardando validação": confira a grade e toque em **Validar** para tirar o aviso. As linhas da **COOPTRO** (entre cidades de Goiás) entram com `php artisan onibus:import-horarios database/data/horarios-cooptro.json`. As **linhas internas do DF** vêm de outro comando, `php artisan onibus:import-df`, que baixa da SEMOB e atualiza linhas, tarifas e horários internos do DF. Rode de novo quando a SEMOB trocar a tabela: horário vencido some do site sozinho.
10. **Horários e feriados:** cole a grade ("05:10 05:40 …") por sentido e calendário, com a fonte; cadastre feriados distritais, municipais e móveis.
11. **Rádio web:** URL oficial do streaming, API Now Playing do AzuraCast e grade de programação (perfil Administrador da rádio).
12. **Convite:** cada empresa tem um código de convite (Empresas); os profissionais o informam no Perfil. Gere um novo se vazar.

## Regras de dados
- **Nunca** cadastrar linha, itinerário ou horário sem fonte. Na dúvida, deixe pendente.
- Dados `DEMO-` são fictícios, existem só fora de produção e aparecem com selo "Demonstração".
- Todas as ações administrativas ficam em `audit_logs` (quem, quando, o quê, IP).

## LGPD
- Exportação: o próprio usuário baixa seus dados em Perfil.
- Exclusão: pedidos ficam com `deletion_requested_at`; a efetivação (anonimização) precisa de procedimento definido com o encarregado de dados — pendência registrada.
- Histórico de posições é apagado automaticamente após `ONIBUS_POSITION_HISTORY_RETENTION_DAYS` (padrão 180 dias).
