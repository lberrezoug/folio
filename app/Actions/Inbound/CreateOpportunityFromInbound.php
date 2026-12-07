<?php

namespace App\Actions\Inbound;

use App\Exceptions\InboundException;
use App\Models\InboundRequest;
use App\Models\Opportunity;
use App\Models\PipelineStage;
use Illuminate\Support\Facades\DB;

/** Opportunity in the first pipeline stage, for the request's company and contact. */
final class CreateOpportunityFromInbound
{
    public function handle(InboundRequest $request, string $title): Opportunity
    {
        return DB::transaction(function () use ($request, $title): Opportunity {
            $locked = InboundRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($locked->company_id === null) {
                throw InboundException::noCompany();
            }

            if ($locked->opportunity_id !== null) {
                throw InboundException::opportunityExists();
            }

            $opportunity = Opportunity::query()->create([
                'company_id' => $locked->company_id,
                'contact_id' => $locked->contact_id,
                'pipeline_stage_id' => PipelineStage::query()->ordered()->value('id'),
                'title' => $title,
            ]);

            $locked->forceFill(['opportunity_id' => $opportunity->id])->save();
            $request->setRawAttributes($locked->getAttributes(), sync: true);

            return $opportunity;
        });
    }
}
