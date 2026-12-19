<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Engine\Proposal;
use App\Domains\Marcenaria\Erp\ContractService;
use App\Domains\Marcenaria\Erp\FiscalService;
use App\Domains\Marcenaria\Erp\ProposalService;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\ContractTemplates;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Propostas, contratos e fiscal (ADR-079). Painel: quotes.manage (propostas e contratos), fiscal.emit (fiscal).
 * Público (sem login, só com o token do link): ver/decidir proposta e ver/assinar contrato.
 */
class MarceneiroProposalController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly ProposalService $prop, private readonly ContractService $contracts, private readonly FiscalService $fiscal) {}

    private function member(Request $r, int $w, string $perm, string $module): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        $this->access->requireModule($m->workshop, $module);

        return $m;
    }

    // ------------------------------------------------------------------ propostas (painel)

    public function list(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'sales');

        return response()->json(['data' => $this->prop->list($m, $r->validate(['status' => ['nullable', 'string', 'max:20']])), 'meta' => ['triggers' => Proposal::TRIGGERS]]);
    }

    public function show(Request $r, int $workshop, int $id): JsonResponse
    {
        return response()->json(['data' => $this->prop->detail($this->member($r, $workshop, 'quotes.manage', 'sales'), $id)]);
    }

    public function terms(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'sales');
        $d = $r->validate(['customer_id' => ['nullable', 'integer'], 'delivery_days' => ['nullable', 'integer', 'min:1', 'max:730'], 'warranty_text' => ['nullable', 'string', 'max:500'],
            'payment_terms' => ['nullable', 'string', 'max:500'], 'conditions' => ['nullable', 'string', 'max:5000'], 'payment_methods' => ['nullable', 'array', 'max:10'], 'payment_methods.*' => ['string', 'max:40'],
            'payment_schedule' => ['nullable', 'array', 'max:12'], 'payment_schedule.*.label' => ['required', 'string', 'max:80'], 'payment_schedule.*.bp' => ['required', 'integer', 'min:1', 'max:10000'],
            'payment_schedule.*.trigger' => ['required', 'in:'.implode(',', array_keys(Proposal::TRIGGERS))], 'payment_schedule.*.due_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'payment_schedule.*.due_on' => ['nullable', 'date']]);
        $this->prop->saveTerms($m, $id, $d);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function link(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'sales');
        $d = $r->validate(['days' => ['nullable', 'integer', 'min:1', 'max:60']]);

        return response()->json(['data' => $this->prop->createLink($m, $id, (int) ($d['days'] ?? 15))], 201);
    }

    public function revokeLink(Request $r, int $workshop, int $link): JsonResponse
    {
        $this->prop->revokeLink($this->member($r, $workshop, 'quotes.manage', 'sales'), $link);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function convert(Request $r, int $workshop, int $id, string $what): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'sales');
        $map = ['aceite-presencial' => 'inperson', 'ordem-de-producao' => 'production_order', 'reserva' => 'reserve', 'compras' => 'purchase', 'contas-a-receber' => 'receivables'];
        $d = $r->validate(['signer_name' => ['nullable', 'string', 'max:120'], 'signer_document' => ['nullable', 'string', 'max:20'], 'note' => ['nullable', 'string', 'max:500']]);
        if ($what === 'aceite-presencial' && empty($d['signer_name'])) {
            return response()->json(['error' => 'validation', 'message' => 'Informe o nome de quem aceitou.'], 422);
        }

        return response()->json(['data' => $this->prop->convert($m, $id, $map[$what], $d)]);
    }

    // ------------------------------------------------------------------ contratos (painel)

    public function templates(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'contracts');

        return response()->json(['data' => $this->contracts->templates($m->workshop_id), 'meta' => ['kinds' => ContractTemplates::KINDS, 'fields' => ContractTemplates::FIELDS, 'esign' => $this->contracts->esignStatus()]]);
    }

    public function saveTemplate(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'contracts');
        $req = $id ? 'sometimes' : 'required';
        $d = $r->validate(['kind' => [$req, 'in:'.implode(',', array_keys(ContractTemplates::KINDS))], 'name' => [$req, 'string', 'max:120'], 'body' => [$req, 'string', 'min:50', 'max:60000'], 'active' => ['nullable', 'boolean']]);
        $t = $this->contracts->saveTemplate($m, $id, $d);

        return response()->json(['data' => ['id' => $t->id, 'version' => $t->version]], $id ? 200 : 201);
    }

    public function reviewTemplate(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'contracts');
        $d = $r->validate(['reviewed_by' => ['required', 'string', 'min:3', 'max:120']]);
        $this->contracts->markReviewed($m, $id, $d['reviewed_by']);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function contracts(Request $r, int $workshop): JsonResponse
    {
        return response()->json(['data' => $this->contracts->list($this->member($r, $workshop, 'quotes.manage', 'contracts'))]);
    }

    public function generateContract(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'contracts');
        $d = $r->validate(['template_id' => ['required', 'integer'], 'quote_id' => ['nullable', 'integer'], 'order_id' => ['nullable', 'integer'], 'customer_id' => ['nullable', 'integer'], 'title' => ['nullable', 'string', 'max:160']]);

        return response()->json(['data' => $this->contracts->generate($m, $d)], 201);
    }

    public function updateContract(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'contracts');
        $this->contracts->updateBody($m, $id, $r->validate(['body' => ['required', 'string', 'min:50', 'max:60000']])['body']);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function sendContract(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'contracts');
        $d = $r->validate(['days' => ['nullable', 'integer', 'min:1', 'max:60']]);

        return response()->json(['data' => $this->contracts->send($m, $id, (int) ($d['days'] ?? 15))]);
    }

    public function cancelContract(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quotes.manage', 'contracts');
        $this->contracts->cancel($m, $id, $r->validate(['reason' => ['required', 'string', 'min:5', 'max:300']])['reason']);

        return response()->json(['data' => ['ok' => true]]);
    }

    // ------------------------------------------------------------------ fiscal (painel)

    public function fiscal(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'fiscal.emit', 'fiscal');

        return response()->json(['data' => ['settings' => $this->fiscal->settings($m), 'rules' => $this->fiscal->rules($m->workshop_id), 'documents' => $this->fiscal->documents($m->workshop_id)]]);
    }

    public function fiscalSettings(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'fiscal.emit', 'fiscal');
        $d = $r->validate(['regime' => ['nullable', 'in:mei,simples,presumido,real'], 'environment' => ['nullable', 'in:homologacao,producao'], 'state_registration' => ['nullable', 'string', 'max:30'],
            'municipal_registration' => ['nullable', 'string', 'max:30'], 'nfse_standard' => ['nullable', 'string', 'max:30'], 'nfe_series' => ['nullable', 'integer', 'min:0', 'max:999'],
            'nfe_next_number' => ['nullable', 'integer', 'min:1', 'max:999999999'], 'nfce_series' => ['nullable', 'integer', 'min:0', 'max:999'], 'nfce_next_number' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'nfce_csc_id' => ['nullable', 'string', 'max:10'], 'nfce_csc' => ['nullable', 'string', 'max:60'], 'accountant_name' => ['nullable', 'string', 'max:120'], 'accountant_contact' => ['nullable', 'string', 'max:200'],
            'enabled' => ['nullable', 'boolean']]);
        $this->fiscal->saveSettings($m, array_filter($d, fn ($v, $k) => ! in_array($k, ['nfce_csc', 'nfce_csc_id'], true) || $v !== null, ARRAY_FILTER_USE_BOTH));

        return response()->json(['data' => ['ok' => true]]);
    }

    public function certificate(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'fiscal.emit', 'fiscal');
        $d = $r->validate(['file' => ['required', 'file', 'max:64'], 'password' => ['required', 'string', 'max:100']]);

        return response()->json(['data' => $this->fiscal->uploadCertificate($m, $r->file('file'), $d['password'])]);
    }

    public function saveRule(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'fiscal.emit', 'fiscal');
        $d = $r->validate(['name' => ['required', 'string', 'max:120'], 'operation' => ['required', 'in:'.implode(',', array_keys(FiscalService::OPERATIONS))], 'document_model' => ['required', 'in:55,65,nfse'],
            'cfop' => ['nullable', 'regex:/^[1-7]\d{3}$/'], 'icms_cst' => ['nullable', 'regex:/^\d{2,3}$/'], 'icms_csosn' => ['nullable', 'regex:/^\d{3}$/'], 'taxes' => ['nullable', 'array', 'max:20'],
            'service_code' => ['nullable', 'string', 'max:20'], 'valid_from' => ['required', 'date'], 'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'], 'approved_by' => ['required', 'string', 'min:3', 'max:120']]);

        return response()->json(['data' => ['id' => $this->fiscal->saveRule($m, $id, $d)->id]], 201);
    }

    public function prepare(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'fiscal.emit', 'fiscal');
        $d = $r->validate(['model' => ['required', 'in:55,65,nfse'], 'pos_sale_id' => ['required_without:order_id', 'nullable', 'integer'], 'order_id' => ['required_without:pos_sale_id', 'nullable', 'integer'],
            'operation' => ['nullable', 'in:'.implode(',', array_keys(FiscalService::OPERATIONS))]]);

        return response()->json(['data' => $this->fiscal->prepare($m, $d)], 201);
    }

    public function emit(Request $r, int $workshop, int $id): JsonResponse
    {
        $this->fiscal->emit($this->member($r, $workshop, 'fiscal.emit', 'fiscal'), $id);
    }

    // ------------------------------------------------------------------ público (token)

    public function publicQuote(string $token): JsonResponse
    {
        return response()->json(['data' => $this->prop->publicView($token)]);
    }

    public function decide(Request $r, string $token): JsonResponse
    {
        $d = $r->validate(['decision' => ['required', 'in:approved,changes_requested,rejected'], 'name' => ['required', 'string', 'min:3', 'max:120'],
            'document' => ['required_if:decision,approved', 'nullable', 'string', 'regex:/^[\d.\-\/ ]{11,20}$/'], 'email' => ['nullable', 'email', 'max:160'],
            'message' => ['required_if:decision,changes_requested', 'nullable', 'string', 'max:2000'], 'address' => ['nullable', 'string', 'max:300'], 'accept' => ['required_if:decision,approved', 'accepted_if:decision,approved']]);

        if (! empty($d['document']) && ! Proposal::maskDocument($d['document'])) {
            return response()->json(['error' => 'validation', 'message' => 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos).', 'errors' => ['document' => ['CPF ou CNPJ inválido.']]], 422);
        }

        return response()->json(['data' => $this->prop->decideByLink($token, $d + ['ip' => $r->ip(), 'user_agent' => (string) $r->userAgent()])]);
    }

    public function publicContract(string $token): JsonResponse
    {
        return response()->json(['data' => $this->contracts->publicView($token)]);
    }

    public function signContract(Request $r, string $token): JsonResponse
    {
        $d = $r->validate(['name' => ['required', 'string', 'min:3', 'max:120'], 'document' => ['required', 'string', 'regex:/^[\d.\-\/ ]{11,20}$/'], 'accept' => ['accepted']]);
        if (! Proposal::maskDocument($d['document'])) {
            return response()->json(['error' => 'validation', 'message' => 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos).', 'errors' => ['document' => ['CPF ou CNPJ inválido.']]], 422);
        }

        return response()->json(['data' => $this->contracts->sign($token, $d + ['ip' => $r->ip(), 'user_agent' => (string) $r->userAgent()])]);
    }
}
