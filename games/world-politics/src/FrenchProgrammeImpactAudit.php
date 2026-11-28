<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/FrenchMovementDocumentReview.php';
require_once __DIR__.'/WageFloorRegime.php';
require_once __DIR__.'/FrenchIsolatedPolicyEvidence.php';

/** Read-only observability of a committed fictional world. Shared indicators
 * are not causal effects of a source document. Missing models are explicit. */
final class FrenchProgrammeImpactAudit
{
    public const VERSION='fr-programme-impact-audit-v1';
    private const DOMAIN_METRICS=[
        'civil-liberties'=>['constitution','assembly','government','worker_pressure'],
        'equality-religion-nationality'=>['constitution','population','government'],
        'family-health-equality'=>['population','health_unserved','pensions','retired_pressure'],
        'equality-migration'=>['population','unemployment','government','foreign_replies'],
        'foreign-defense'=>['foreign_replies','defense_budget_bills','eu_decisions'],
        'europe'=>['foreign_replies','eu_decisions','trade_effective','foreign_pending'],
        'national-service-equality'=>['defense_budget_bills','population','unemployment'],
        'money-debt'=>['currency','debt','interest','cash','price_index'],
        'education'=>['school_unserved','service_funding','public_expense'],
        'public-administration'=>['government','service_funding','public_expense'],
        'tax'=>['public_revenue','public_expense','debt','finance_bills'],
        'public-services'=>['service_funding','health_unserved','school_unserved','government'],
        'judicial-independence'=>['constitution','assembly','government'],
        'territorial-administration'=>['government','population','service_funding'],
        'democratic-rights'=>['constitution','assembly','government','deputy_count'],
        'infrastructure'=>['industrial_investment','service_funding','gdp','school_unserved','health_unserved'],
        'labor-ownership'=>['wage_regime','wage_floor','worker_pressure','unemployment','firm_capacity','public_equity'],
        'industry'=>['industrial_investment','firm_capacity','gdp','unemployment'],
        'trade'=>['trade_effective','eu_decisions','foreign_replies','gdp'],
        'agriculture-environment'=>['population','gdp','firm_capacity'],
        'defense-digital'=>['defense_budget_bills','industrial_investment','public_expense'],
        'territorial-security'=>['government','service_funding','foreign_replies','defense_budget_bills'],
        'social-protection-equality'=>['pensions','health_unserved','retired_pressure','social_budget_bills'],
        'international-cooperation'=>['foreign_replies','foreign_pending','trade_effective'],
        'language'=>['school_unserved','service_funding'],
        'equality-nationality'=>['constitution','population','government'],
        'civil-liberties-media'=>['constitution','assembly','government'],
        'religious-freedom'=>['constitution','government'],
        'family-equality'=>['population','pensions','health_unserved'],
        'institutions'=>['constitution','government','assembly','deputy_count'],
        'culture'=>['public_expense','service_funding'],
        'religion-education'=>['constitution','school_unserved','service_funding'],
        'labor'=>['wage_regime','wage_floor','worker_pressure','unemployment'],
        'economy'=>['gdp','firm_capacity','unemployment','public_revenue','public_equity'],
        'environment'=>['public_expense','population','firm_capacity'],
        'social-protection'=>['pensions','health_unserved','retired_pressure','social_budget_bills'],
        'symbols'=>['constitution']
    ];
    private const RIGHTS=[
        'programme:1','programme:2','programme:3','programme:4','programme:5','programme:8','programme:9',
        'programme:10','programme:11','programme:14','programme:15','programme:16','programme:18','programme:23','programme:24',
        'manifesto:2','manifesto:4','manifesto:5','manifesto:6','manifesto:7','manifesto:8','manifesto:9','manifesto:10',
        'manifesto:11','manifesto:12','manifesto:13','manifesto:14','manifesto:16','manifesto:20'
    ];
    private static function scalar(array $a,array $path):mixed{
        foreach($path as $k){if(!is_array($a)||!array_key_exists($k,$a))return null;$a=$a[$k];}
        return is_int($a)||is_string($a)||is_bool($a)?$a:null;
    }
    public static function report(array $ledger,array $dom,array $econ,?array $dip=null,?string $committedDay=null):array{
        $w=$ledger['world'];$day=$committedDay??$dom['day'];
        // The signed institutional journal records the last event date.
        // Participation ticks are signed on the prior day; legacy worlds may
        // have no daily institutional events. Neither is a publication mismatch.
        if($ledger['day']>$day)throw new \DomainException('Institutional evidence is newer than committed day');
        foreach([$dom,$econ,...($dip===null?[]:[$dip])] as $s)
            if(($s['world_id']??null)!==$w||($s['day']??null)!==$day)throw new \DomainException('Programme audit requires one committed world and day');
        $r=$dom['days']===[]?[]:$dom['days'][array_key_last($dom['days'])];
        if($r!==[]&&$r['day']!==$day)throw new \DomainException('Uncommitted domestic observation');
        $finance=null;
        if(isset($ledger['fr_v1']['finance_json'])){
            require_once __DIR__.'/FrenchCareerFinance.php';$finance=FrenchCareerFinance::law($ledger);
        }
        $billCount=static function(?array $f,?string $filter=null):?int{
            if($f===null)return null;
            return count(array_filter($f['bills'],static fn($b)=>$filter===null||str_contains($b['policy_id'],$filter)));
        };
        $foreign=null;$pending=null;
        if($dip!==null){
            $foreign=0;$pending=0;
            foreach($dip['proposals'] as $p){
                if(($p['from']??null)!=='state_fr')continue;
                if(($p['responded_on']??null)!==null&&$p['responded_on']<=$day)$foreign++;
                elseif(in_array($p['status']??null,['pending','pending_response'],true))$pending++;
            }
        }
        $values=[
            'constitution'=>$ledger['constitution_revision']??null,'assembly'=>$ledger['assembly']??null,
            'government'=>$ledger['government']??null,
            'deputy_count'=>count(array_filter(array_keys($ledger['active']),fn($o)=>str_starts_with($o,'deputy-'))),
            'currency'=>$r['currency']??null,'cash'=>$dom['balance']??null,'public_revenue'=>$r['revenue']??null,
            'public_expense'=>$r['expense']??null,'worker_pressure'=>$r['pressure']['workers']??null,
            'retired_pressure'=>$r['pressure']['retired']??null,'gdp'=>self::scalar($r,['macro','real_gdp']),
            'debt'=>self::scalar($r,['treasury','debt']),'interest'=>self::scalar($r,['treasury','interest']),
            'price_index'=>self::scalar($r,['macro','price_index_scaled']),'unemployment'=>self::scalar($r,['macro','unemployment_bps']),
            'population'=>self::scalar($r,['population','indicators','population']),
            'service_funding'=>self::scalar($r,['services','primary_funding_bps']),
            'health_unserved'=>self::scalar($r,['services','health','unserved_bed_demand_proxy']),
            'school_unserved'=>self::scalar($r,['services','education','unserved_pupils_proxy']),
            'pensions'=>self::scalar($r,['services','pensions','recipients_proxy']),
            'wage_regime'=>self::scalar($r,['social_economy','wage_floor_regime','mode']),
            'wage_floor'=>self::scalar($r,['social_economy','monthly_net_floor_minor']),
            'firm_capacity'=>self::scalar($r,['firms','capacity_index_bps']),
            'industrial_investment'=>self::scalar($r,['industrial','total_paid_minor']),
            'public_equity'=>self::scalar($r,['public_equity','financial_assets_at_cost_minor']),
            'finance_bills'=>$billCount($finance),'defense_budget_bills'=>$billCount($finance,'-defense-'),
            'social_budget_bills'=>$billCount($finance,'social-budget-'),
            'foreign_replies'=>$foreign,'foreign_pending'=>$pending,
            'eu_decisions'=>isset($econ['eu_trade_decisions'])?count($econ['eu_trade_decisions']):null,
            'trade_effective'=>count(array_filter($econ['policies'],fn($p)=>$p['status']==='effective'&&(($p['from']??null)==='state_fr'||($p['to']??null)==='state_fr')))
        ];
        $source=FrenchMovementDocumentReview::report();$rows=[];$proxy=WageFloorRegime::POLICY;$evidence=FrenchIsolatedPolicyEvidence::report();
        foreach($source['documents'] as $doc)foreach($doc['points'] as $point){
            $id=$doc['id'].':'.$point['point'];$keys=self::DOMAIN_METRICS[$point['domain']]??throw new \LogicException('Unmapped observation domain');
            $available=array_values(array_filter($keys,fn($k)=>$values[$k]!==null));
            $review=in_array($id,self::RIGHTS,true)||$point['rights_review_required'];
            $mapped=$point['executable_policy_ids']===[$proxy];
            $policy=$mapped?($dom['policies'][$proxy]??null):null;
            $active=$mapped&&in_array($proxy,$r['active_policies']??[],true);
            if($active&&($policy===null||$policy['authorized_on']===null||$policy['authorized_on']>=$day||$policy['effective_on']>$day))
                throw new \DomainException('Active proxy has no legal authorization');
            $state=!$mapped?'no_executable_mapping':($active?'partial_proxy_active':($policy===null?'not_proposed':($policy['authorized_on']===null?'pending_legal_authorization':'authorized_not_active')));
            $rows[]=['id'=>$id,'document'=>$doc['id'],'point'=>$point['point'],'domain'=>$point['domain'],'coverage'=>$point['coverage'],
                'implementation_state'=>$state,'rights_review_required'=>$review,'indicators'=>$available,
                'missing_indicators'=>array_values(array_diff($keys,$available)),
                'effect_attributed_to_point'=>false,'programme_fully_implemented'=>false,
                'independent_counterfactual_required'=>true,
                'historical_partial_counterfactual'=>$mapped?$evidence['run_id']:null,
                'source_policy'=>$mapped?$proxy:null,'legal_authorization_observed'=>$policy!==null&&$policy['authorized_on']!==null,
                'limitations'=>array_values(array_filter([
                    $review?'independent_rights_and_constitutional_review_required':null,
                    !$mapped?'no_reviewed_executable_mapping':null,
                    $point['domain']==='territorial-security'?'no_policing_or_coercive_capacity_model':null,
                    in_array($point['domain'],['foreign-defense','defense-digital','national-service-equality'],true)?'no_operational_military_readiness_model':null,
                    'shared_indicators_are_not_point_specific_causal_reactions'
                ]))];
        }
        return ['version'=>self::VERSION,'world_id'=>$w,'day'=>$day,'source_sha'=>$source['reference_sha'],
            'classification'=>'fictional_world_observation_not_causal_forecast','institutional_event_day'=>$ledger['day'],
            'points'=>$rows,'indicators'=>$values,'historical_partial_counterfactual'=>$evidence,'points_reported'=>count($rows),'fully_implemented_points'=>0,
            'observed_points'=>count(array_filter($rows,fn($p)=>$p['indicators']!==[])),
            'missing_channels'=>['programme_specific_foreign_reactions','independent_point_counterfactuals','policing_and_security_outcomes','operational_military_readiness','rights_violation_outcomes'],
            'candidate_admission_granted'=>false,'changes_world_state'=>false];
    }
}
