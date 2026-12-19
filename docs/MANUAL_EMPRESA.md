# Manual da empresa — Central de operação

Acesso: **/admin/operacao** (responsável pela empresa, gestor de frota e fiscal com vínculo aprovado). Cada empresa só vê os próprios ônibus, motoristas e mensagens. A exceção são as ocorrências no mapa, que aparecem para todas as empresas.

## Frota e mapa
- **Ônibus:** todos os veículos da empresa, em operação ou parados, com prefixo e placa.
- **Operação:** quem está operando cada ônibus, turno, linha e destino, e há quanto tempo chegou a última posição.
- **A bordo (app):** usuários do app que tocaram em "Estou neste ônibus", com a proporção sobre a capacidade cadastrada. **Não é a lotação real.**
- **Último terminal:** horário de entrada e de saída nas últimas 24 h.
- **Mapa:** mostra os ônibus da empresa e todas as ocorrências ativas de qualquer empresa. Contorno amarelo indica ocorrência registrada pela sua empresa.

## Mensagens
- **Conversas:** uma por motorista ou cobrador aprovado. O número vermelho indica mensagens não lidas.
- **Comunicado para todos:** envia a mesma mensagem a todos os profissionais aprovados.
- **Segurança:** em movimento, o motorista só vê um aviso de "nova mensagem". Ele lê e responde **com o ônibus parado**, com respostas prontas de um toque ou texto. O servidor bloqueia o envio dele acima de 5 km/h.
- **Status:** "lida" e "enviada" indicam se o motorista já leu.

## Avisos automáticos
Na aba **Avisos automáticos**, crie regras do tipo "**na chegada** à Rodoviária X" ou "**na saída** de qualquer terminal", opcionalmente de uma linha. Quando o GPS detecta o evento:
- **Enviar ao motorista:** a mensagem chega na tela dele como "Aviso automático" (lida só com o ônibus parado).
- **Avisar a central:** aparece no sino do painel, por exemplo "Ônibus 12345 chegou a Rodoviária B às 14:32".

Use as variáveis {prefixo}, {linha}, {destino}, {terminal} e {hora} no texto. As regras podem ser pausadas ou apagadas; o painel mostra quantas vezes cada uma disparou. Só responsável e gestor de frota criam regras; o fiscal vê.

## Rodoviárias (check-in / check-out)
- **Registro automático:** entrada e saída são gravadas quando o ônibus em operação entra ou sai do raio de 150 m de um terminal cadastrado. Não depende de o motorista tocar em nada.
- **Filtros:** por dia e por terminal. A tabela mostra a permanência e quais ônibus estão no terminal agora.

## Tempo de percurso
- **O que é uma viagem:** da saída de um terminal até a chegada ao terminal seguinte.
- **O que aparece:** por linha e sentido, a média, a mediana, o mínimo e o máximo, e a média por período do dia (madrugada, picos, entre picos, noite).
- **O que é descartado:** voltas ao mesmo terminal (manobras), percursos com menos de 2 minutos e percursos com mais de 6 horas.

## Ocorrências
- **Todas as empresas:** assistências e situações atípicas registradas por motoristas de qualquer empresa.
- **Prioridade:** urgentes (pedido de assistência, acidente, ônibus quebrado) da sua empresa aparecem primeiro, com destaque vermelho.
- **Quem relatou:** nas ocorrências da sua empresa aparece o nome do motorista; nas de outras empresas, só o nome da empresa.
- **Seu ônibus mais próximo:** o painel mostra qual é e a que distância está, para apoiar o atendimento.

## Requisitos
- **Terminais e rodoviárias:** precisam estar cadastrados com coordenadas, com fonte oficial; o simulador de demonstração já traz terminais fictícios.
- **Tempo real:** mensagens e alertas chegam na hora com o Reverb configurado; sem ele, o painel se atualiza sozinho a cada 10 a 30 segundos.

## Rastreadores físicos
Em **Veículos → Rastreadores**, cadastre o GPS embarcado do ônibus. O token aparece **uma única vez**: copie e configure no aparelho (ou no servidor do fabricante) para enviar as posições a `POST /api/v1/trackers/positions`. As posições só aparecem no mapa enquanto um motorista estiver com a operação iniciada naquele veículo (é ele quem informa linha e sentido). Use **Novo token** se o anterior vazar e **Desativar** ao retirar o aparelho.
