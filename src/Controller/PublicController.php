<?php

/**
 * Propostas - página pública da proposta (sem login).
 *
 * Rotas: GET  /plugins/propostas/p/{token}
 *        POST /plugins/propostas/p/{token}/aceitar
 *        POST /plugins/propostas/p/{token}/duvida
 *        GET  /plugins/propostas/p/{token}/csrf (token anti-falsificação novo, pedido pela página antes de enviar)
 *        POST /plugins/propostas/p/{token}/visto (a página confirma que foi vista; muda Enviada -> Visualizada)
 *        qualquer outro /plugins/propostas/p/... -> aviso "Proposta não encontrada" (404)
 * Para acesso externo, exponha só estas rotas (exemplo de Nginx no README).
 * Os POST passam pela checagem de CSRF do próprio GLPI (campo _glpi_csrf_token; no /visto, o cabeçalho X-Glpi-Csrf-Token).
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Controller;

use Glpi\Controller\AbstractController;
use Glpi\Http\Firewall;
use Glpi\Security\Attribute\SecurityStrategy;
use GlpiPlugin\Propostas\Marca;
use GlpiPlugin\Propostas\Origem;
use GlpiPlugin\Propostas\Proposta;
use GlpiPlugin\Propostas\Regras;
use GlpiPlugin\Propostas\Acesso;
use GlpiPlugin\Propostas\Ajustes;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PublicController extends AbstractController
{
    private const TOKEN = '[A-Za-z0-9_-]{43}';

    /** Envios (aceite + dúvida) permitidos por IP (ou rede /64 do IPv6) a cada hora. */
    private const LIMITE_POR_HORA = 20;

    /**
     * Pedidos de apoio da página (/csrf e /visto) por IP a cada hora. Cada abertura gasta dois; a folga
     * é para muita gente atrás do mesmo IP (empresa). Contador separado do de envios.
     */
    private const LIMITE_APOIO_POR_HORA = 300;

    private const TABELA_TENTATIVAS = 'glpi_plugin_propostas_tentativas';

    /** Linha gravada por estourouLimite() nesta requisição. */
    private int $tentativa_id = 0;

    #[Route('/p/{token}', name: 'proposta_publica', requirements: ['token' => self::TOKEN], methods: ['GET'])]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function ver(Request $request, string $token): Response
    {
        $proposta = Proposta::buscarPorToken($token);
        $indisponivel = $this->verificarDisponivel($proposta);
        if ($indisponivel !== null) {
            return $indisponivel;
        }

        // Prévia de link (WhatsApp, Teams, Slack...) não é o cliente abrindo a proposta.
        $user_agent = (string) $request->headers->get('User-Agent', '');
        if (!Acesso::ehRobo($user_agent)) {
            $proposta->registrarAbertura((string) $request->getClientIp(), $user_agent);
        }

        return $this->paginaProposta($proposta, $token, [
            'sucesso' => $request->query->get('ok') === 'duvida' ? 'duvida' : null,
        ]);
    }

    // Sem "methods": o roteador de plugins do GLPI 11.0.4 (PluginsRouterListener) não passa o método da
    // requisição ao Symfony e compara tudo como GET, então uma rota só-POST nunca casa. O POST é
    // conferido aqui dentro.
    #[Route('/p/{token}/aceitar', name: 'proposta_aceitar', requirements: ['token' => self::TOKEN])]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function aceitar(Request $request, string $token): Response
    {
        if (!$request->isMethod(Request::METHOD_POST)) {
            return new RedirectResponse($this->caminho($token), Response::HTTP_SEE_OTHER);
        }

        $proposta = Proposta::buscarPorToken($token);
        $indisponivel = $this->verificarDisponivel($proposta) ?? $this->verificarLimite($request);
        if ($indisponivel !== null) {
            return $indisponivel;
        }

        $nome  = (string) $request->request->get('nome', '');
        $cargo = (string) $request->request->get('cargo', '');
        $erros = $proposta->aceitar(
            $nome,
            (string) $request->request->get('cpf', ''),
            $cargo,
            $request->request->get('declaracao') === '1',
            (string) $request->getClientIp(),
            (string) $request->headers->get('User-Agent', ''),
            (string) $request->request->get('declaracao_hash', '')
        );
        if ($erros !== []) {
            $encerrada = $this->encerradaAgora($token);
            if ($encerrada !== null) {
                return $encerrada;
            }
            return $this->paginaProposta($proposta, $token, [
                'form_aberto' => 'aceite',
                'erros'       => $erros,
                'valores'     => ['nome' => $nome, 'cargo' => $cargo],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse($this->caminho($token), Response::HTTP_SEE_OTHER);
    }

    /**
     * Token anti-falsificação novo. O da página fica na sessão, que expira com 24 minutos parada: o
     * cliente que lê com calma e depois aceita levaria um "ação não permitida" do GLPI. A página pede
     * este antes de enviar; sem sessão, esta requisição abre uma nova.
     */
    #[Route('/p/{token}/csrf', name: 'proposta_csrf', requirements: ['token' => self::TOKEN])]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function csrf(Request $request, string $token): Response
    {
        $proposta = Proposta::buscarPorToken($token);
        if ($proposta === null) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }
        // Link vencido ou recusada não tem formulário para enviar (a página aceita não pede token).
        if (Regras::situacaoDoLink((string) $proposta->fields['status'], $proposta->isLinkExpirado()) !== null) {
            return new JsonResponse(null, Response::HTTP_GONE);
        }
        if ($this->estourouLimite($request, 'apoio|', self::LIMITE_APOIO_POR_HORA)) {
            return new JsonResponse(null, Response::HTTP_TOO_MANY_REQUESTS);
        }

        return new JsonResponse(['token' => \Session::getNewCSRFToken()], Response::HTTP_OK, ['Cache-Control' => 'no-store, private']);
    }

    /**
     * A página avisa que foi vista de verdade (ficou visível na tela por alguns segundos ou foi rolada).
     * Filtro de links do e-mail e prévias pedem o endereço, mas não rodam o JavaScript da página.
     */
    // Sem "methods": ver o comentário de aceitar().
    #[Route('/p/{token}/visto', name: 'proposta_visto', requirements: ['token' => self::TOKEN])]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function visto(Request $request, string $token): Response
    {
        $proposta = Proposta::buscarPorToken($token);
        if (
            !$request->isMethod(Request::METHOD_POST) || $proposta === null
            || Regras::situacaoDoLink((string) $proposta->fields['status'], $proposta->isLinkExpirado()) !== null
        ) {
            return new Response(status: Response::HTTP_NOT_FOUND);
        }
        if ($this->estourouLimite($request, 'apoio|', self::LIMITE_APOIO_POR_HORA)) {
            return new Response(status: Response::HTTP_TOO_MANY_REQUESTS);
        }
        $user_agent = (string) $request->headers->get('User-Agent', '');
        if (!Acesso::ehRobo($user_agent)) {
            $proposta->confirmarVisualizacao((string) $request->getClientIp(), $user_agent);
        }

        return new Response(status: Response::HTTP_NO_CONTENT, headers: ['Cache-Control' => 'no-store, private']);
    }

    // Sem "methods": ver o comentário de aceitar().
    #[Route('/p/{token}/duvida', name: 'proposta_duvida', requirements: ['token' => self::TOKEN])]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function duvida(Request $request, string $token): Response
    {
        if (!$request->isMethod(Request::METHOD_POST)) {
            return new RedirectResponse($this->caminho($token), Response::HTTP_SEE_OTHER);
        }

        $proposta = Proposta::buscarPorToken($token);
        $indisponivel = $this->verificarDisponivel($proposta) ?? $this->verificarLimite($request);
        if ($indisponivel !== null) {
            return $indisponivel;
        }

        $nome     = (string) $request->request->get('nome', '');
        $mensagem = (string) $request->request->get('mensagem', '');
        $erros = $proposta->registrarDuvida(
            $nome,
            $mensagem,
            (string) $request->getClientIp(),
            (string) $request->headers->get('User-Agent', '')
        );
        if ($erros !== []) {
            $encerrada = $this->encerradaAgora($token, $erros);
            if ($encerrada !== null) {
                return $encerrada;
            }
            return $this->paginaProposta($proposta, $token, [
                'form_aberto' => 'duvida',
                'erros'       => $erros,
                'valores'     => ['nome' => $nome, 'mensagem' => $mensagem],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Âncora própria: sem ela o navegador mantém a #responder do formulário e abre longe do aviso.
        return new RedirectResponse($this->caminho($token) . '?ok=duvida#aviso', Response::HTTP_SEE_OTHER);
    }

    /**
     * Qualquer outro endereço em /p/ (token com formato errado, link cortado ao copiar, caminho extra):
     * o mesmo aviso "Proposta não encontrada" da marca, em vez da página de erro do GLPI. Prioridade
     * baixa, para as rotas acima sempre casarem antes.
     */
    #[Route('/p/{resto}', name: 'proposta_invalida', requirements: ['resto' => '.*'], priority: -100)]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function invalida(): Response
    {
        return $this->verificarDisponivel(null) ?? new Response(status: Response::HTTP_NOT_FOUND);
    }

    /**
     * Resposta recusada porque o consultor mexeu na proposta no mesmo instante (recusa, reabrir, cancelar):
     * busca de novo pelo token e mostra a página de aviso, em vez de desenhar o conteúdo atual (que pode
     * ser um rascunho em edição) para um link que já não vale.
     *
     * @param list<string> $erros mostrados na página da aceita (a dúvida que não foi enviada)
     */
    private function encerradaAgora(string $token, array $erros = []): ?Response
    {
        $proposta = Proposta::buscarPorToken($token);
        // Aceita noutra aba enquanto esta enviava: mostra a página da aceita. O aceite repetido vai sem erro;
        // a dúvida leva o erro, senão o cliente não fica sabendo que ela não foi enviada.
        if ($proposta !== null && $proposta->fields['status'] === Proposta::STATUS_ACEITA) {
            return $erros === []
                ? new RedirectResponse($this->caminho($token), Response::HTTP_SEE_OTHER)
                : $this->paginaProposta($proposta, $token, ['erros' => $erros], Response::HTTP_CONFLICT);
        }

        return $this->verificarDisponivel($proposta);
    }

    /**
     * Link inexistente/revogado (404), recusada ou expirado (410). Proposta aceita continua visível.
     */
    private function verificarDisponivel(?Proposta $proposta): ?Response
    {
        if ($proposta === null) {
            return $this->pagina('@propostas/publico/indisponivel.html.twig', [
                'tipo'     => 'nao_encontrada',
                'titulo'   => 'Proposta não encontrada',
                'mensagem' => Ajustes::texto('erro_nao_encontrada'),
            ], Response::HTTP_NOT_FOUND);
        }

        $situacao = Regras::situacaoDoLink((string) $proposta->fields['status'], $proposta->isLinkExpirado());
        if ($situacao === 'encerrada') {
            return $this->pagina('@propostas/publico/indisponivel.html.twig', [
                'tipo'     => 'encerrada',
                'titulo'   => 'Proposta encerrada',
                'mensagem' => Ajustes::texto('erro_encerrada'),
            ], Response::HTTP_GONE);
        }

        if ($situacao === 'expirada') {
            return $this->pagina('@propostas/publico/indisponivel.html.twig', [
                'tipo'     => 'expirada',
                'titulo'   => 'Proposta expirada',
                'mensagem' => Ajustes::preencher(Ajustes::texto('erro_expirada'), ['numero' => $proposta->getNumero()]),
            ], Response::HTTP_GONE);
        }

        return null;
    }

    /**
     * Envios (aceite e dúvida) do IP na última hora: passou do limite, a página de "muitas tentativas".
     */
    private function verificarLimite(Request $request): ?Response
    {
        if (!$this->estourouLimite($request, '', self::LIMITE_POR_HORA)) {
            return null;
        }

        return $this->pagina('@propostas/publico/indisponivel.html.twig', [
            'tipo'     => 'limite',
            'titulo'   => 'Muitas tentativas',
            'mensagem' => Ajustes::texto('erro_limite'),
        ], Response::HTTP_TOO_MANY_REQUESTS);
    }

    /**
     * Conta o pedido do IP na última hora numa tabela própria (o IP fica só em hash). O grupo entra no
     * hash e separa os contadores na mesma tabela ('' = envios, como sempre foi).
     */
    private function estourouLimite(Request $request, string $grupo, int $maximo): bool
    {
        global $DB;

        $ip_hash = hash_hmac('sha256', $grupo . Origem::deIp((string) $request->getClientIp()), (string) (new \GLPIKey())->get());
        $agora   = new \DateTimeImmutable();
        $limite  = $agora->modify('-1 hour')->format('Y-m-d H:i:s');

        $DB->delete(self::TABELA_TENTATIVAS, ['date_creation' => ['<', $limite]]);
        // Grava antes de contar: envios simultâneos se enxergam e no máximo o limite passa.
        $DB->insert(self::TABELA_TENTATIVAS, ['ip_hash' => $ip_hash, 'date_creation' => $agora->format('Y-m-d H:i:s')]);
        $this->tentativa_id = (int) $DB->insertId();
        $envios = countElementsInTable(self::TABELA_TENTATIVAS, [
            'ip_hash'       => $ip_hash,
            'date_creation' => ['>=', $limite],
        ]);
        if ($envios > $maximo) {
            $this->desfazerTentativa();

            return true;
        }

        return false;
    }

    /**
     * Desfaz o registro do envio que estourou o limite (para o bloqueio não se estender sozinho).
     */
    private function desfazerTentativa(): void
    {
        global $DB;

        if ($this->tentativa_id > 0) {
            $DB->delete(self::TABELA_TENTATIVAS, ['id' => $this->tentativa_id]);
            $this->tentativa_id = 0;
        }
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function paginaProposta(Proposta $proposta, string $token, array $extra = [], int $status = Response::HTTP_OK): Response
    {
        return $this->pagina('@propostas/publico/proposta.html.twig', $extra + [
            'p'           => $proposta->getDadosPublicos(),
            // Com a âncora, a página devolvida com erro abre no quadro de decisão, onde fica o aviso.
            'acao_aceite' => $this->caminho($token) . '/aceitar#responder',
            'acao_duvida' => $this->caminho($token) . '/duvida#responder',
            'acao_csrf'   => $this->caminho($token) . '/csrf',
            // Em todo status com página: cada visita confirmada conta no último acesso e no número de acessos.
            // Só a primeira muda Enviada -> Visualizada (Proposta::confirmarVisualizacao).
            'acao_visto'  => $this->caminho($token) . '/visto',
            'visto_csrf'  => \Session::getNewCSRFToken(),
            'form_aberto' => null,
            'erros'       => [],
            'valores'     => [],
            'sucesso'     => null,
        ], $status);
    }

    /**
     * Caminho relativo ao host: funciona tanto pelo endereço interno quanto pelo externo. Começa pela pasta do
     * GLPI (root_doc, vazia quando o GLPI está na raiz; "/glpi" em https://host/glpi/).
     */
    private function caminho(string $token): string
    {
        global $CFG_GLPI;

        return ($CFG_GLPI['root_doc'] ?? '') . '/plugins/propostas/p/' . $token;
    }

    /**
     * @param array<string, mixed> $parametros
     */
    private function pagina(string $template, array $parametros, int $status = Response::HTTP_OK): Response
    {
        $response = new Response(status: $status);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Só rodam os scripts do template (com o nonce desta resposta), não um injetado no conteúdo.
        $nonce = base64_encode(random_bytes(16));
        $response->headers->set('Content-Security-Policy', "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; script-src 'nonce-$nonce'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

        // Logotipo, cores e textos da configuração, em todas as páginas públicas (proposta e avisos).
        return $this->render($template, $parametros + ['marca' => Marca::dadosPublicos(), 't' => Ajustes::textos(), 'csp_nonce' => $nonce], $response);
    }
}
