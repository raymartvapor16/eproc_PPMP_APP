<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Ppmp extends Model
{
    use HasFactory, SoftDeletes;

    public const RECYCLE_BIN_RETENTION_MONTHS = 6;

    public static array $milestoneFields = [
        'prepared_at',
        'head_submitted_at',
        'head_received_at',
        'head_approved_at',
        'review_submitted_at',
        'budget_received_at',
        'budget_approved_at',
        'budget_head_received_at',
        'budget_head_approved_at',
        'pacco_received_at',
        'pacco_approved_at',
        'pacco_head_received_at',
        'pacco_head_approved_at',
        'oppmo_received_at',
        'oppmo_approved_at',
        'oppmo_head_received_at',
        'oppmo_head_approved_at',
        'app_preparer_received_at',
        'app_preparer_approved_at',
        'governor_received_at',
        'governor_approved_at',
        'twg_received_at',
        'twg_approved_at',
        'ready_to_print_at',
        'enduser_received_at',
        'admin_received_at',
    ];

    public static array $amendmentFields = [
        'amendment_status',
        'requested_amendment_type',
        'requested_amendment_reason',
        'requested_amendment_scope',
        'requested_supplemental_purpose',
        'requested_supplemental_specify',
        'amendment_type',
        'amendment_reason',
        'amendment_scope',
        'supplemental_purpose',
        'supplemental_purpose_specify',
        'amendment_requested_at',
        'amendment_approved_at',
    ];

    protected $with = ['milestones', 'amendment'];

    protected array $pendingMilestoneAttributes = [];
    protected array $pendingAmendmentAttributes = [];

    protected $fillable = [
        'uuid',
        'parent_id',
        'tracking_number',
        'ppmp_number',
        'office_id',
        'implementing_unit',
        'program_name',
        'program_name_id',
        'created_by',
        'title',
        'source_of_fund',
        'fund_source_id',
        'account_code',
        'account_code_id',
        'fiscal_year',
        'plan_type',
        'is_annual',
        'is_continuation',
        'baseline_annual_budget',
        'delivery_period',
        'place_of_delivery',
        'payment_method',
        'additional_condition',
        'warranty_and_other_terms',
        'attachment_list_data',
        'app_data',
        'total_budget',
        'status',
        'twg_reviewer_id',
        'budget_reviewer_id',
        'oppmo_reviewer_id',
        'amendment_status',
        'amendment_type',
        'amendment_scope',
        'amendment_reason',
        'supplemental_purpose',
        'supplemental_purpose_specify',
        'requested_amendment_type',
        'requested_amendment_scope',
        'requested_amendment_reason',
        'requested_supplemental_purpose',
        'requested_supplemental_specify',
        'amendment_requested_at',
        'amendment_approved_at',
        'prepared_at',
        'head_submitted_at',
        'head_approved_at',
        'review_submitted_at',
        'budget_received_at',
        'budget_approved_at',
        'budget_head_received_at',
        'budget_head_approved_at',
        'pacco_received_at',
        'pacco_approved_at',
        'pacco_head_received_at',
        'pacco_head_approved_at',
        'oppmo_received_at',
        'oppmo_approved_at',
        'oppmo_head_received_at',
        'oppmo_head_approved_at',
        'app_preparer_received_at',
        'app_preparer_approved_at',
        'governor_received_at',
        'governor_approved_at',
        'twg_received_at',
        'twg_approved_at',
        'ready_to_print_at',
        'head_received_at',
        'enduser_received_at',
        'admin_received_at',
        'deleted_by',
        'delete_reason',
    ];

    protected $casts = [
        'is_annual' => 'boolean',
        'is_continuation' => 'boolean',
        'baseline_annual_budget' => 'decimal:2',
        'account_code_id' => 'integer',
        'program_name_id' => 'integer',
        'twg_reviewer_id' => 'integer',
        'budget_reviewer_id' => 'integer',
        'oppmo_reviewer_id' => 'integer',
        'attachment_list_data' => 'array',
        'app_data' => 'array',
        'total_budget' => 'decimal:2',
    ];

    public function setAttribute($key, $value)
    {
        if (in_array($key, self::$milestoneFields, true)) {
            $this->pendingMilestoneAttributes[$key] = $value;
            if ($this->relationLoaded('milestones') && $this->milestones) {
                $this->milestones->setAttribute($key, $value);
            }
            return $this;
        }

        if (in_array($key, self::$amendmentFields, true)) {
            $this->pendingAmendmentAttributes[$key] = $value;
            if ($this->relationLoaded('amendment') && $this->amendment) {
                $this->amendment->setAttribute($key, $value);
            }
            return $this;
        }

        return parent::setAttribute($key, $value);
    }

    public function getAttribute($key)
    {
        if (in_array($key, self::$milestoneFields, true)) {
            if (array_key_exists($key, $this->pendingMilestoneAttributes)) {
                $val = $this->pendingMilestoneAttributes[$key];
                return $val ? Carbon::parse($val) : null;
            }

            return $this->milestones?->getAttribute($key);
        }

        if (in_array($key, self::$amendmentFields, true)) {
            if (array_key_exists($key, $this->pendingAmendmentAttributes)) {
                $val = $this->pendingAmendmentAttributes[$key];
                if (in_array($key, ['amendment_requested_at', 'amendment_approved_at'], true) && $val) {
                    return Carbon::parse($val);
                }
                return $val;
            }

            return $this->amendment?->getAttribute($key);
        }

        return parent::getAttribute($key);
    }

    public function update(array $attributes = [], array $options = [])
    {
        $milestoneUpdates = [];
        $amendmentUpdates = [];
        $ppmpUpdates = [];

        foreach ($attributes as $key => $value) {
            if (in_array($key, self::$milestoneFields, true)) {
                $milestoneUpdates[$key] = $value;
            } elseif (in_array($key, self::$amendmentFields, true)) {
                $amendmentUpdates[$key] = $value;
            } else {
                $ppmpUpdates[$key] = $value;
            }
        }

        $saved = true;
        if (!empty($ppmpUpdates)) {
            $saved = parent::update($ppmpUpdates, $options);
        }

        if (!empty($milestoneUpdates)) {
            $milestone = ($this->relationLoaded('milestones') && $this->milestones && $this->milestones->exists)
                ? $this->milestones
                : PpmpMilestone::firstOrCreate(['ppmp_id' => $this->id]);
            $milestone->update($milestoneUpdates);
            $this->setRelation('milestones', $milestone);
        }

        if (!empty($amendmentUpdates)) {
            $amendment = ($this->relationLoaded('amendment') && $this->amendment && $this->amendment->exists)
                ? $this->amendment
                : PpmpAmendment::firstOrCreate(['ppmp_id' => $this->id]);
            $amendment->update($amendmentUpdates);
            $this->setRelation('amendment', $amendment);
        }

        return $saved;
    }

    public function save(array $options = [])
    {
        $saved = parent::save($options);

        if ($saved && $this->exists) {
            if (!empty($this->pendingMilestoneAttributes)) {
                $milestone = ($this->relationLoaded('milestones') && $this->milestones && $this->milestones->exists)
                    ? $this->milestones
                    : PpmpMilestone::firstOrCreate(['ppmp_id' => $this->id]);
                $milestone->update($this->pendingMilestoneAttributes);
                $this->pendingMilestoneAttributes = [];
                $this->setRelation('milestones', $milestone);
            }

            if (!empty($this->pendingAmendmentAttributes)) {
                $amendment = ($this->relationLoaded('amendment') && $this->amendment && $this->amendment->exists)
                    ? $this->amendment
                    : PpmpAmendment::firstOrCreate(['ppmp_id' => $this->id]);
                $amendment->update($this->pendingAmendmentAttributes);
                $this->pendingAmendmentAttributes = [];
                $this->setRelation('amendment', $amendment);
            }
        }

        return $saved;
    }

    protected static function booted()
    {
        static::created(function ($ppmp) {
            $milestoneData = array_merge(
                ['ppmp_id' => $ppmp->id],
                $ppmp->pendingMilestoneAttributes ?? []
            );
            $milestone = PpmpMilestone::firstOrCreate(['ppmp_id' => $ppmp->id], $milestoneData);
            if (!$milestone->wasRecentlyCreated && !empty($ppmp->pendingMilestoneAttributes)) {
                $milestone->update($ppmp->pendingMilestoneAttributes);
            }
            $ppmp->pendingMilestoneAttributes = [];
            $ppmp->setRelation('milestones', $milestone);

            $amendmentData = array_merge(
                ['ppmp_id' => $ppmp->id],
                $ppmp->pendingAmendmentAttributes ?? []
            );
            $amendment = PpmpAmendment::firstOrCreate(['ppmp_id' => $ppmp->id], $amendmentData);
            if (!$amendment->wasRecentlyCreated && !empty($ppmp->pendingAmendmentAttributes)) {
                $amendment->update($ppmp->pendingAmendmentAttributes);
            }
            $ppmp->pendingAmendmentAttributes = [];
            $ppmp->setRelation('amendment', $amendment);
        });

        static::saved(function ($ppmp) {
            try {
                if (class_exists(\App\Models\MonitoringProject::class)) {
                    \App\Models\MonitoringProject::syncFromPpmp($ppmp);
                }
            } catch (\Throwable $e) {

            }
        });
    }

    public function isTrustFund(): bool
    {
        if ($this->fund_source_id) {
            $fs = $this->fundSource ?: FundSource::find($this->fund_source_id);
            if ($fs) {
                return $fs->isTrustFund();
            }
        }

        if ($this->source_of_fund) {
            static $routeCache = [];
            if (!array_key_exists($this->source_of_fund, $routeCache)) {
                $fundSource = FundSource::where('name', $this->source_of_fund)->first();
                $routeCache[$this->source_of_fund] = $fundSource ? $fundSource->workflow_route : null;
            }

            if ($routeCache[$this->source_of_fund] !== null) {
                return $routeCache[$this->source_of_fund] === 'pacco';
            }

            if (stripos($this->source_of_fund, 'trust') !== false) {
                return true;
            }
        }

        if ($this->relationLoaded('items')) {
            return $this->items->contains(function ($item) {
                return ($item->fund_source_id && $item->fundSource && $item->fundSource->isTrustFund()) ||
                    ($item->source_of_fund && stripos($item->source_of_fund, 'trust') !== false);
            });
        }

        return $this->items()->where(function ($q) {
            $q->where('source_of_fund', 'like', '%trust%')
              ->orWhereHas('fundSource', function ($sub) {
                  $sub->where('workflow_route', 'pacco')->orWhere('category', 'Trust Fund');
              });
        })->exists();
    }

    public function getRootAnnualPpmp(): self
    {
        $current = $this;
        $visited = [$this->id];
        while ($current->parent_id) {
            if (in_array($current->parent_id, $visited, true)) {
                break;
            }
            $visited[] = $current->parent_id;
            $parent = $current->parent;
            if (!$parent) {
                break;
            }
            $current = $parent;
        }
        return $current;
    }

    public function getFamilyIds(): array
    {
        $root = $this->getRootAnnualPpmp();
        $ids = [$root->id];
        $queue = [$root->id];
        $maxIterations = 50;
        $iterations = 0;

        while (!empty($queue) && $iterations < $maxIterations) {
            $iterations++;
            $childIds = self::whereIn('parent_id', $queue)
                ->whereNotIn('id', $ids)
                ->pluck('id')
                ->all();
            if (empty($childIds)) {
                break;
            }
            $ids = array_values(array_unique(array_merge($ids, $childIds)));
            $queue = $childIds;
        }

        if (!in_array($this->id, $ids, true)) {
            $ids[] = $this->id;
        }

        return $ids;
    }

    public static function normalizeTrackingNumber(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }
        return strtoupper(preg_replace('/\s+/', '', trim($raw)));
    }

    public static function isTrackingNumberTaken(string $trackingNumber, array $excludeIds = []): bool
    {
        $normalized = self::normalizeTrackingNumber($trackingNumber);
        if ($normalized === '') {
            return false;
        }

        $query = self::whereRaw('UPPER(TRIM(tracking_number)) = ?', [$normalized]);
        if (!empty($excludeIds)) {
            $query->whereNotIn('id', $excludeIds);
        }

        return $query->exists();
    }

    public function isInfrastructure(): bool
    {
        if (!empty($this->tracking_number) && stripos((string) $this->tracking_number, 'INFRA') !== false) {
            return true;
        }

        if ($this->relationLoaded('items')) {
            return $this->items->contains(function ($item) {
                return !empty($item->project_type) && stripos((string) $item->project_type, 'infra') !== false;
            });
        }

        return $this->items()->where('project_type', 'like', '%infra%')->exists();
    }

    public function getIsInfrastructureAttribute(): bool
    {
        return $this->isInfrastructure();
    }

    protected $appends = [
        'default_signatories',
        'is_trust_fund',
        'workflow_route',
        'is_infrastructure',
        'office_head_name',
        'office_head_designation',
        'pre_submission_checks',
        'is_published_to_pims',
        'pims_published_at',
        'pending_cell_comments_count',
        'current_stage_office_id',
        'current_stage_user_id',
        'submitted_by_head_user',
    ];

    public function getIsTrustFundAttribute(): bool
    {
        return $this->isTrustFund();
    }

    public function getWorkflowRouteAttribute(): string
    {
        return $this->isTrustFund() ? 'pacco' : 'budget';
    }

    public function getSubmittedByHeadUserAttribute(): ?array
    {
        $head = null;
        $officeHeadLoaded = $this->relationLoaded('office') && $this->office && $this->office->relationLoaded('head');

        if ($officeHeadLoaded) {
            $candidate = $this->office->head;
            if ($candidate && $candidate->is_active && $candidate->approval_status === 'approved') {
                $head = $candidate;
            }
        } elseif ($this->office_id) {
            $head = User::with('pnpkiSignature')
                ->withRole('head')
                ->where('office_id', $this->office_id)
                ->where('is_active', true)
                ->where('approval_status', 'approved')
                ->orderByDesc('id')
                ->first();
        }

        if (!$head) {
            return null;
        }

        return [
            'id' => $head->id,
            'name' => $head->name,
            'designation' => $head->designation,
            'signature_path' => $head->signature_path,
            'pnpki_signature' => $head->relationLoaded('pnpkiSignature') ? $head->pnpkiSignature?->toArray() : null,
        ];
    }

    public function getCurrentStageOfficeIdAttribute(): ?int
    {
        if (!in_array($this->status, ['BUDGET_HEAD_REVIEW', 'PACCO_HEAD_REVIEW', 'OPPMO_HEAD_REVIEW'], true)) {
            return null;
        }

        $stage = \App\Support\ReviewHeadResolver::stageForStatus($this->status);
        return $stage ? \App\Support\ReviewHeadResolver::resolveOfficeIdForStage($stage, $this) : null;
    }

    public function getCurrentStageUserIdAttribute(): ?int
    {
        if (!in_array($this->status, ['BUDGET_HEAD_REVIEW', 'PACCO_HEAD_REVIEW', 'OPPMO_HEAD_REVIEW', 'APP_PREPARER_REVIEW', 'GOVERNOR_REVIEW'], true)) {
            return null;
        }

        $stage = \App\Support\ReviewHeadResolver::stageForStatus($this->status);
        return $stage ? \App\Support\ReviewHeadResolver::resolveHeadUserForStage($stage, $this)?->id : null;
    }

    public function getOfficeHeadNameAttribute(): ?string
    {
        if ($this->relationLoaded('office') && $this->office) {
            if ($this->office->relationLoaded('head') && $this->office->head && !empty($this->office->head->name)) {
                return $this->office->head->name;
            }
            if (!empty($this->office->head_name) && $this->office->head_name !== 'NA') {
                return $this->office->head_name;
            }
        }

        if ($this->relationLoaded('creator') && $this->creator && $this->creator->relationLoaded('office') && $this->creator->office) {
            if ($this->creator->office->relationLoaded('head') && $this->creator->office->head && !empty($this->creator->office->head->name)) {
                return $this->creator->office->head->name;
            }
            if (!empty($this->creator->office->head_name) && $this->creator->office->head_name !== 'NA') {
                return $this->creator->office->head_name;
            }
        }

        if ($this->relationLoaded('signatures') && $this->signatures) {
            $headSig = $this->signatures->firstWhere('role', 'head');
            if ($headSig) {
                if ($headSig->relationLoaded('user') && $headSig->user && !empty($headSig->user->name)) {
                    return $headSig->user->name;
                }
                if (!empty($headSig->signer_name)) {
                    return $headSig->signer_name;
                }
            }
        }

        return null;
    }

    public function getOfficeHeadDesignationAttribute(): ?string
    {
        if ($this->relationLoaded('office') && $this->office) {
            if ($this->office->relationLoaded('head') && $this->office->head && !empty($this->office->head->designation)) {
                return $this->office->head->designation;
            }
            if (!empty($this->office->designation) && $this->office->designation !== 'NA') {
                return $this->office->designation;
            }
        }

        if ($this->relationLoaded('creator') && $this->creator && $this->creator->relationLoaded('office') && $this->creator->office) {
            if ($this->creator->office->relationLoaded('head') && $this->creator->office->head && !empty($this->creator->office->head->designation)) {
                return $this->creator->office->head->designation;
            }
            if (!empty($this->creator->office->designation) && $this->creator->office->designation !== 'NA') {
                return $this->creator->office->designation;
            }
        }

        if ($this->relationLoaded('signatures') && $this->signatures) {
            $headSig = $this->signatures->firstWhere('role', 'head');
            if ($headSig) {
                if ($headSig->relationLoaded('user') && $headSig->user && !empty($headSig->user->designation)) {
                    return $headSig->user->designation;
                }
                if (!empty($headSig->signer_designation)) {
                    return $headSig->signer_designation;
                }
            }
        }

        return 'HEAD OF OFFICE';
    }

    public function getPendingCellCommentsCountAttribute(): int
    {
        if ($this->relationLoaded('cellComments')) {
            return $this->cellComments->where('status', 'pending')->count();
        }
        return 0;
    }

    public function toArray()
    {
        $array = parent::toArray();
        $serializedMilestones = $array['milestones'] ?? null;
        if ($this->relationLoaded('milestones') || !empty($this->pendingMilestoneAttributes)) {
            foreach (self::$milestoneFields as $field) {
                if (!array_key_exists($field, $this->pendingMilestoneAttributes) && is_array($serializedMilestones) && array_key_exists($field, $serializedMilestones)) {
                    $array[$field] = $serializedMilestones[$field];
                } else {
                    $val = $this->getAttribute($field);
                    $array[$field] = $val instanceof \DateTimeInterface ? $this->serializeDate($val) : $val;
                }
            }
        }
        $serializedAmendment = $array['amendment'] ?? null;
        foreach (self::$amendmentFields as $field) {
            if (!array_key_exists($field, $this->pendingAmendmentAttributes) && is_array($serializedAmendment) && array_key_exists($field, $serializedAmendment)) {
                $array[$field] = $serializedAmendment[$field];
            } else {
                $val = $this->getAttribute($field);
                $array[$field] = $val instanceof \DateTimeInterface ? $this->serializeDate($val) : $val;
            }
        }
        if (str_ends_with($this->status ?? '', '_RETURNED')) {
            $array['latest_return_remarks'] = $this->getLatestReturnRemarks();
        } else {
            $array['latest_return_remarks'] = null;
        }
        return $array;
    }

    public function getLatestReturnRemarks(): ?array
    {

        if ($this->relationLoaded('reviews')) {
            $review = $this->reviews
                ->filter(fn ($r) => $r->action === 'return' || str_ends_with((string) $r->status_after, '_RETURNED'))
                ->sortByDesc('acted_at')
                ->first();
        } else {
            $review = $this->reviews()
                ->with('reviewer')
                ->where(function ($q) {
                    $q->where('action', 'return')
                      ->orWhere('status_after', 'like', '%_RETURNED');
                })
                ->latest('acted_at')
                ->first();
        }

        if ($review && !empty($review->remarks)) {
            return [
                'remarks' => $review->remarks,
                'reviewer_name' => $review->reviewer?->name,
                'reviewer_role' => $review->reviewer_role,
                'acted_at' => $review->acted_at ? $review->acted_at->toIso8601String() : null,
                'status_after' => $review->status_after,
            ];
        }

        if ($this->relationLoaded('routes')) {
            $route = $this->routes
                ->filter(fn ($r) => str_ends_with((string) $r->action, '_RETURNED') || str_ends_with((string) $r->status, '_RETURNED'))
                ->sortByDesc('acted_at')
                ->first();
        } else {
            $route = $this->routes()
                ->with('fromUser')
                ->where(function ($q) {
                    $q->where('action', 'like', '%_RETURNED')
                      ->orWhere('status', 'like', '%_RETURNED');
                })
                ->latest('acted_at')
                ->first();
        }

        if ($route && !empty($route->remarks)) {
            return [
                'remarks' => $route->remarks,
                'reviewer_name' => $route->fromUser?->name,
                'reviewer_role' => $route->from_role,
                'acted_at' => ($route->acted_at ?? $route->submitted_at) ? ($route->acted_at ?? $route->submitted_at)->toIso8601String() : null,
                'status_after' => $route->status,
            ];
        }

        return null;
    }

    public function hasAppGenerated(): bool
    {
        $raw = $this->attributes['app_data'] ?? null;
        $data = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!empty($data) && is_array($data)) {

            if (!empty($data['needs_regeneration'])) {
                return false;
            }
            if (!empty($data['is_generated'])) {
                return true;
            }
            if (!empty($data['rows']) && count($data['rows']) > 0) {
                return true;
            }
        }

        return false;
    }

    public function hasAttachmentListGenerated(): bool
    {
        $raw = $this->attributes['attachment_list_data'] ?? null;
        $data = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!empty($data) && is_array($data)) {
            if (!empty($data['rows']) || !empty($data['attachment_lists']) || !empty($data['is_generated']) || !empty($data['saved_at']) || count($data) > 0) {
                return true;
            }
        }

        $atts = $this->relationLoaded('attachments') ? $this->attachments : $this->attachments()->get();
        return $atts->contains(function ($att) {
            $filename = $att->original_filename ?? $att->file_name ?? '';
            $isPdf = ($att->mime_type === 'application/pdf') || str_ends_with(strtolower($filename), '.pdf');
            return $isPdf && $att->attachment_type === 'ATTACHMENT_LIST_DOC';
        });
    }

    public function marketScoping()
    {
        return $this->hasOne(PpmpMarketScoping::class, 'ppmp_id');
    }

    public function hasMarketScopingForm(): bool
    {
        if ($this->relationLoaded('marketScoping') ? ($this->marketScoping !== null) : $this->marketScoping()->exists()) {
            return true;
        }

        if ($this->parent_id && !$this->is_continuation) {
            $curr = $this->parent;
            $depth = 0;
            while ($curr && $depth < 10) {
                if ($curr->marketScoping()->exists()) {
                    return true;
                }
                $curr = $curr->parent;
                $depth++;
            }
        }

        return false;
    }

    public function hasMarketScopingPdf(): bool
    {
        if ($this->hasMarketScopingForm()) {
            return true;
        }

        $atts = $this->relationLoaded('attachments') ? $this->attachments : $this->attachments()->get();

        if ($atts->isEmpty() && $this->parent_id && !$this->is_continuation) {
            $ancestorIds = [];
            $curr = $this->parent;
            while ($curr && count($ancestorIds) < 10) {
                $ancestorIds[] = $curr->id;
                $curr = $curr->parent;
            }
            if (!empty($ancestorIds)) {
                $atts = PpmpAttachment::whereIn('ppmp_id', $ancestorIds)->get();
            }
        }

        return $atts->contains(function ($att) {
            $filename = $att->original_filename ?? $att->file_name ?? '';
            $isPdf = ($att->mime_type === 'application/pdf') || str_ends_with(strtolower($filename), '.pdf');
            if (!$isPdf) return false;

            if ($att->attachment_type === 'MARKET_SCOPING') {
                return true;
            }

            $fname = strtolower($filename);
            return str_contains($fname, 'market') || str_contains($fname, 'scoping');
        });
    }

    public function getPreSubmissionChecksAttribute(): array
    {
        $app = $this->hasAppGenerated();
        $attachmentList = $this->hasAttachmentListGenerated();
        $marketScopingForm = $this->hasMarketScopingForm();
        $marketScoping = $marketScopingForm || $this->hasMarketScopingPdf();

        $isReady = $attachmentList && $marketScoping;

        return [
            'app_generated' => $app,
            'attachment_list_generated' => $attachmentList,
            'market_scoping_generated' => $marketScopingForm,
            'market_scoping_attached' => $marketScoping,
            'can_submit' => $isReady,
            'is_ready' => $isReady,
        ];
    }

    public function getDefaultSignatoriesAttribute(): array
    {
        $signatories = \App\Models\PpmpSignatory::getActiveSignatories();
        $budget = $signatories->firstWhere('signatory_type', 'budget_requirement');
        $pacco = $signatories->firstWhere('signatory_type', 'pacco_requirement');
        $bac = $signatories->firstWhere('signatory_type', 'bac_secretariat');
        $bacInfra = $signatories->firstWhere('signatory_type', 'bac_secretariat_infra');
        $gov = $signatories->firstWhere('signatory_type', 'approved_by');

        $appPrepared = $signatories->firstWhere('signatory_type', 'app_prepared_by');
        $appPreparedInfra = $signatories->firstWhere('signatory_type', 'app_prepared_by_infra');
        $appReviewed = $signatories->firstWhere('signatory_type', 'app_reviewed_by');
        $appReviewedInfra = $signatories->firstWhere('signatory_type', 'app_reviewed_by_infra');
        $appRecommending = $signatories->firstWhere('signatory_type', 'app_recommending');
        $appApproved = $signatories->firstWhere('signatory_type', 'app_approved_by');

        $isInfra = $this->isInfrastructure();

        $bacGoodsEntry = [
            'name' => $bac ? $bac->name : 'NORJANNA M. CAMAGUIN, MPA',
            'position' => $bac ? $bac->position : 'PGDH - OPPMO',
        ];
        $bacInfraEntry = [
            'name' => $bacInfra ? $bacInfra->name : 'Engr. Shiela Mae A. Zapanta, MPA',
            'position' => $bacInfra ? $bacInfra->position : 'Administrative Officer IV, PMO / Head, BAC Secretariat for Infrastructure Projects',
        ];

        $appPreparedGoodsEntry = [
            'name' => $appPrepared ? $appPrepared->name : 'GINA MAE B. CARBAQUEL',
            'position' => $appPrepared ? $appPrepared->position : 'ADAS II',
        ];
        $appPreparedInfraEntry = [
            'name' => $appPreparedInfra ? $appPreparedInfra->name : 'Katleen Kay C. Manalang',
            'position' => $appPreparedInfra ? $appPreparedInfra->position : 'OPPMO Staff (INFRA)',
        ];

        $appReviewedGoodsEntry = [
            'name' => $appReviewed ? $appReviewed->name : $bacGoodsEntry['name'],
            'position' => $appReviewed ? $appReviewed->position : $bacGoodsEntry['position'],
        ];
        $appReviewedInfraEntry = [
            'name' => $appReviewedInfra ? $appReviewedInfra->name : $bacInfraEntry['name'],
            'position' => $appReviewedInfra ? $appReviewedInfra->position : $bacInfraEntry['position'],
        ];

        return [
            'head_of_office' => [
                'name' => $this->office_head_name,
                'position' => $this->office_head_designation,
            ],
            'submitted_by' => [
                'name' => $this->office_head_name,
                'position' => $this->office_head_designation,
            ],
            'budget_requirement' => [
                'name' => $budget ? $budget->name : 'DESSAMIE BUAT-SANCHEZ, CPA, JD',
                'position' => $budget ? $budget->position : 'PGDH - PBO',
            ],
            'pacco_requirement' => [
                'name' => $pacco ? $pacco->name : 'MAY FERNANDO-UY, CPA',
                'position' => $pacco ? $pacco->position : 'Provincial Accountant',
            ],
            'bac_secretariat' => $isInfra ? $bacInfraEntry : $bacGoodsEntry,
            'bac_secretariat_infra' => $bacInfraEntry,
            'approved_by' => [
                'name' => $gov ? $gov->name : 'HON. YVONNE R. CAGAS',
                'position' => $gov ? $gov->position : 'Provincial Governor',
            ],
            'app_prepared_by' => $isInfra ? $appPreparedInfraEntry : $appPreparedGoodsEntry,
            'app_prepared_by_infra' => $appPreparedInfraEntry,
            'app_reviewed_by' => $isInfra ? $appReviewedInfraEntry : $appReviewedGoodsEntry,
            'app_reviewed_by_infra' => $appReviewedInfraEntry,
            'app_recommending' => [
                'name' => $appRecommending ? $appRecommending->name : ($budget ? $budget->name : 'DESSAMIE BUAT-SANCHEZ, CPA, JD'),
                'position' => $appRecommending ? $appRecommending->position : ($budget ? $budget->position : 'PGDH - PBO / BAC - Chairman'),
            ],
            'app_approved_by' => [
                'name' => $appApproved ? $appApproved->name : ($gov ? $gov->name : 'HON. YVONNE R. CAGAS'),
                'position' => $appApproved ? $appApproved->position : ($gov ? $gov->position : 'Provincial Governor'),
            ],
        ];
    }

    public function getAppDataAttribute(mixed $value): mixed
    {
        $data = is_string($value) ? json_decode($value, true) : $value;
        if (!is_array($data)) {
            return $data;
        }

        $defaultSignatories = $this->default_signatories;
        $appPrepared = $defaultSignatories['app_prepared_by'] ?? null;
        $appReviewed = $defaultSignatories['app_reviewed_by'] ?? null;
        $appRecommending = $defaultSignatories['app_recommending'] ?? null;
        $appApproved = $defaultSignatories['app_approved_by'] ?? null;

        if (!empty($appPrepared['name'])) {
            $data['prepared_by_name'] = $appPrepared['name'];
        }
        if (!empty($appPrepared['position'])) {
            $data['prepared_by_position'] = $appPrepared['position'];
        }
        if (!empty($appReviewed['name'])) {
            $data['reviewed_by_name'] = $appReviewed['name'];
        }
        if (!empty($appReviewed['position'])) {
            $data['reviewed_by_position'] = $appReviewed['position'];
        }
        if (!empty($appRecommending['name'])) {
            $data['recommending_name'] = $appRecommending['name'];
        }
        if (!empty($appRecommending['position'])) {
            $data['recommending_position'] = $appRecommending['position'];
        }
        if (!empty($appApproved['name'])) {
            $data['approved_by_name'] = $appApproved['name'];
        }
        if (!empty($appApproved['position'])) {
            $data['approved_by_position'] = $appApproved['position'];
        }

        if (!empty($data['rows']) && is_array($data['rows'])) {
            $unit = trim((string)($this->implementing_unit ?? ($this->relationLoaded('office') ? ($this->office?->name ?? '') : '')));
            $prog = trim((string)($this->program_name ?? ''));
            $expectedEndUser = ($unit !== '' && $prog !== '')
                ? "{$unit} - {$prog}"
                : ($unit !== '' ? $unit : ($prog !== '' ? $prog : 'Implementing Unit'));

            foreach ($data['rows'] as &$row) {
                if (!isset($row['endUser'])) {
                    $row['endUser'] = $expectedEndUser;
                    continue;
                }
                $currentEndUser = trim((string)$row['endUser']);
                if (
                    $currentEndUser === '' ||
                    strcasecmp($currentEndUser, 'implementing unit') === 0 ||
                    ($prog !== '' && strcasecmp($currentEndUser, $prog) === 0) ||
                    ($unit !== '' && $prog !== '' && strcasecmp($currentEndUser, $unit) === 0)
                ) {
                    $row['endUser'] = $expectedEndUser;
                }
            }
            unset($row);
        }

        return $data;
    }

    public function parent()
    {
        return $this->belongsTo(Ppmp::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Ppmp::class, 'parent_id');
    }

    public function office()
    {
        return $this->belongsTo(Office::class, 'office_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items()
    {
        return $this->hasMany(PpmpItem::class, 'ppmp_id');
    }

    public function attachments()
    {
        return $this->hasMany(PpmpAttachment::class, 'ppmp_id');
    }

    public function reviews()
    {
        return $this->hasMany(PpmpReview::class, 'ppmp_id');
    }

    public function signatures()
    {
        return $this->hasMany(PpmpSignature::class, 'ppmp_id');
    }

    public function routes()
    {
        return $this->hasMany(PpmpRoute::class, 'ppmp_id');
    }

    public function changeLogs()
    {
        return $this->hasMany(PpmpChangeLog::class, 'ppmp_id');
    }

    public function notifications()
    {
        return $this->hasMany(SystemNotification::class, 'ppmp_id');
    }

    public function systemNotifications()
    {
        return $this->hasMany(SystemNotification::class, 'ppmp_id');
    }

    public function monitoringProjects()
    {
        return $this->hasMany(MonitoringProject::class, 'ppmp_id');
    }

    public function purchaseRequests()
    {
        return $this->hasMany(PurchaseRequest::class, 'ppmp_id');
    }

    public function cellComments()
    {
        return $this->hasMany(PpmpCellComment::class, 'ppmp_id')->orderBy('created_at', 'asc');
    }

    public function accountCodeRef()
    {
        return $this->belongsTo(AccountCode::class, 'account_code_id');
    }

    public function accountCode()
    {
        return $this->belongsTo(AccountCode::class, 'account_code_id');
    }

    public function fundSourceRef()
    {
        return $this->belongsTo(FundSource::class, 'fund_source_id');
    }

    public function fundSource()
    {
        return $this->belongsTo(FundSource::class, 'fund_source_id');
    }

    public function programNameRef()
    {
        return $this->belongsTo(ProgramName::class, 'program_name_id');
    }

    public function programName()
    {
        return $this->belongsTo(ProgramName::class, 'program_name_id');
    }

    public function twgReviewer()
    {
        return $this->belongsTo(User::class, 'twg_reviewer_id');
    }

    public function budgetReviewer()
    {
        return $this->belongsTo(User::class, 'budget_reviewer_id');
    }

    public function oppmoReviewer()
    {
        return $this->belongsTo(User::class, 'oppmo_reviewer_id');
    }

    public function milestones()
    {
        return $this->hasOne(PpmpMilestone::class, 'ppmp_id')->withDefault();
    }

    public function amendment()
    {
        return $this->hasOne(PpmpAmendment::class, 'ppmp_id')->withDefault();
    }

    public function attachmentLists()
    {
        return $this->hasMany(PpmpAttachmentList::class, 'ppmp_id');
    }

    public function syncAttachmentLists(array $data): void
    {
        if (empty($data)) return;

        $attachmentLists = $data['attachment_lists'] ?? [];
        if (!empty($attachmentLists) && is_array($attachmentLists)) {
            foreach ($attachmentLists as $key => $list) {
                $rawItemId = is_numeric($key) ? (int)$key : null;
                $itemId = ($rawItemId && $rawItemId > 0 && PpmpItem::where('id', $rawItemId)->where('ppmp_id', $this->id)->exists()) ? $rawItemId : null;
                PpmpAttachmentList::updateOrCreate(
                    [
                        'ppmp_id' => $this->id,
                        'item_id' => $itemId,
                    ],
                    [
                        'item_no' => $list['itemNo'] ?? null,
                        'project_title' => $list['project_title'] ?? ($data['project_title'] ?? $this->title),
                        'office_name' => $list['office_name'] ?? ($data['office_name'] ?? $this->implementing_unit),
                        'total_budget' => isset($list['total_budget']) && is_numeric($list['total_budget']) ? (float)$list['total_budget'] : (float)($data['total_budget'] ?? 0),
                        'charges' => $list['charges'] ?? ($data['charges'] ?? null),
                        'place_of_delivery' => $list['place_of_delivery'] ?? ($data['place_of_delivery'] ?? $this->place_of_delivery),
                        'payment_method' => $list['payment_method'] ?? ($data['payment_method'] ?? $this->payment_method),
                        'delivery_period' => $list['delivery_period'] ?? ($data['delivery_period'] ?? $this->delivery_period),
                        'additional_condition' => $list['additional_condition'] ?? ($data['additional_condition'] ?? $this->additional_condition),
                        'other_terms' => $list['other_terms'] ?? ($data['other_terms'] ?? $this->warranty_and_other_terms),
                        'rows' => $list['rows'] ?? [],
                        'prepared_by_name' => $data['prepared_by_name'] ?? null,
                        'prepared_by_position' => $data['prepared_by_position'] ?? null,
                        'submitted_by_name' => $data['submitted_by_name'] ?? null,
                        'submitted_by_position' => $data['submitted_by_position'] ?? null,
                        'approved_by_name' => $data['approved_by_name'] ?? null,
                        'approved_by_position' => $data['approved_by_position'] ?? null,
                        'is_approved' => !empty($data['approved_by_name']),
                    ]
                );
            }
        } elseif (!empty($data['rows'])) {
            PpmpAttachmentList::updateOrCreate(
                [
                    'ppmp_id' => $this->id,
                    'item_id' => $data['active_item_id'] ?? null,
                ],
                [
                    'item_no' => 1,
                    'project_title' => $data['project_title'] ?? $this->title,
                    'office_name' => $data['office_name'] ?? $this->implementing_unit,
                    'total_budget' => isset($data['total_budget']) && is_numeric($data['total_budget']) ? (float)$data['total_budget'] : (float)($this->total_budget ?? 0),
                    'charges' => $data['charges'] ?? null,
                    'place_of_delivery' => $data['place_of_delivery'] ?? $this->place_of_delivery,
                    'payment_method' => $data['payment_method'] ?? $this->payment_method,
                    'delivery_period' => $data['delivery_period'] ?? $this->delivery_period,
                    'additional_condition' => $data['additional_condition'] ?? $this->additional_condition,
                    'other_terms' => $data['other_terms'] ?? $this->warranty_and_other_terms,
                    'rows' => $data['rows'] ?? [],
                    'prepared_by_name' => $data['prepared_by_name'] ?? null,
                    'prepared_by_position' => $data['prepared_by_position'] ?? null,
                    'submitted_by_name' => $data['submitted_by_name'] ?? null,
                    'submitted_by_position' => $data['submitted_by_position'] ?? null,
                    'approved_by_name' => $data['approved_by_name'] ?? null,
                    'approved_by_position' => $data['approved_by_position'] ?? null,
                    'is_approved' => !empty($data['approved_by_name']),
                ]
            );
        }
    }

    public function getIsPublishedToPimsAttribute(): bool
    {
        if ($this->relationLoaded('monitoringProjects')) {
            if ($this->monitoringProjects->where('pims_status', 'PUBLISHED')->isNotEmpty()) {
                return true;
            }
            if (empty($this->tracking_number)) {
                return false;
            }
            return MonitoringProject::getPublishedDateByTracker($this->tracking_number) !== false;
        }

        return MonitoringProject::where(function ($q) {
            $q->where('ppmp_id', $this->id);
            if (!empty($this->tracking_number)) {
                $q->orWhere('pr_number', $this->tracking_number);
            }
        })->where('pims_status', 'PUBLISHED')->exists();
    }

    public function getPimsPublishedAtAttribute(): ?string
    {
        if ($this->relationLoaded('monitoringProjects')) {
            $proj = $this->monitoringProjects->where('pims_status', 'PUBLISHED')->first();
            if ($proj) {
                return $proj->pims_published_at?->toIso8601String();
            }
            if (empty($this->tracking_number)) {
                return null;
            }
            $date = MonitoringProject::getPublishedDateByTracker($this->tracking_number);
            if ($date === false || $date === null) {
                return null;
            }
            return is_string($date) ? $date : (method_exists($date, 'toIso8601String') ? $date->toIso8601String() : (string) $date);
        }

        $date = MonitoringProject::where(function ($q) {
            $q->where('ppmp_id', $this->id);
            if (!empty($this->tracking_number)) {
                $q->orWhere('pr_number', $this->tracking_number);
            }
        })->where('pims_status', 'PUBLISHED')->value('pims_published_at');

        return $date ? (is_string($date) ? $date : (method_exists($date, 'toIso8601String') ? $date->toIso8601String() : (string) $date)) : null;
    }

    public function deletedByUser()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function cleanupAttachmentsFromStorage(): void
    {
        $attachments = $this->relationLoaded('attachments')
            ? $this->attachments
            : $this->attachments()->get();

        foreach ($attachments as $att) {
            if (!empty($att->storage_path)) {
                try {
                    if (Storage::disk('local')->exists($att->storage_path)) {
                        Storage::disk('local')->delete($att->storage_path);
                    }
                    if (Storage::disk('public')->exists($att->storage_path)) {
                        Storage::disk('public')->delete($att->storage_path);
                    }
                } catch (\Throwable $e) {
                    // Continue purging even if file was already removed from disk
                }
            }
        }
    }

    public static function purgeExpiredRecycled(): int
    {
        $cutoff = now()->subMonths(self::RECYCLE_BIN_RETENTION_MONTHS);
        $expired = static::onlyTrashed()
            ->where('deleted_at', '<=', $cutoff)
            ->with('attachments')
            ->get();

        $purgedCount = 0;
        foreach ($expired as $ppmp) {
            $snapshot = [
                'uuid' => $ppmp->uuid,
                'tracking_number' => $ppmp->tracking_number,
                'title' => $ppmp->title,
                'deleted_at' => $ppmp->deleted_at?->toIso8601String(),
                'deleted_by' => $ppmp->deleted_by,
            ];
            $ppmpId = $ppmp->id;
            $ppmp->cleanupAttachmentsFromStorage();
            $ppmp->forceDelete();
            AuditLog::log('PPMP_PURGED_AUTO', 'ppmps', $ppmpId, $snapshot, null, null);
            $purgedCount++;
        }

        return $purgedCount;
    }
}
