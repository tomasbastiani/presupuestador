<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsumptionRule extends Model
{
    protected $fillable = ['work_item_id', 'kind', 'material_id', 'labor_task_id', 'formula', 'waste_pct', 'condition', 'explanation_template', 'sort_order'];

    protected $casts = ['waste_pct' => 'decimal:2', 'sort_order' => 'integer'];

    public function workItem(): BelongsTo
    {
        return $this->belongsTo(WorkItem::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withoutGlobalScopes();
    }

    public function laborTask(): BelongsTo
    {
        return $this->belongsTo(LaborTask::class)->withoutGlobalScopes();
    }
}
