<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/FrenchV1Policy.php';
require_once __DIR__.'/FrenchConcordAccession.php';

/** Point coverage remains a review record, not a candidate admission.
 * Concord accession is a separate counterfactual path. Rights-sensitive proposals stay non-executable. */
final class FrenchMovementDocumentReview
{
    public const VERSION='fr-movement-document-coverage-v1';
    public static function report():array{
        $p=json_decode(file_get_contents(__DIR__.'/../data/fr-movement-document-coverage-v1.json'),true,32,JSON_THROW_ON_ERROR);
        $claims=json_decode(file_get_contents(__DIR__.'/../data/fr-movement-accession-claims-v1.json'),true,16,JSON_THROW_ON_ERROR);
        if(($claims['schema']??'')!=='fr-movement-accession-claims-v1'
            ||($claims['programme_url']??'')!=='https://www.les-nationalistes.com/notre-combat/programme/'
            ||($claims['manifesto_url']??'')!=='https://www.les-nationalistes.com/notre-combat/manifeste-nationaliste/')
            throw new \DomainException('Invalid accession claims');
        $p['accession_context']=array_replace($p['accession_context'],$claims);
        unset($p['accession_context']['schema']);
        if($p['schema']!==self::VERSION||$p['person_reference']!=='campaign2027-yvan-benedetti'||$p['programme_complete']!==false||count($p['documents'])!==2
            ||$p['accession_context']['crisis_grants_office']!==false||$p['accession_context']['tactical_path_modelled']!==true
            ||$p['accession_context']['concord_grants_office_in_open_window']!==true)
            throw new \DomainException('Invalid documentary coverage');
        $a=$p['accession_context'];
        $claimIds=array_column($a['published_claims']??[],'id');
        $contract=FrenchConcordAccession::contract();
        if($a['source_document']!=='programme'||$a['source_section']!=='preamble'||$a['manifesto_document']!=='manifesto'
            ||$a['manifesto_legitimacy_points']!==[10,11,12]||$a['certified_election_required_for_public_career']!==false
            ||$a['unconstitutional_rupture_scored']!==false||$a['public_career_binding']===''
            ||$a['path']!==$contract['version']||$a['concord_days_for_office']!==$contract['concord_days_for_office']
            ||$a['career_rank_affected']!==false
            ||$claimIds!==['regime-unable-to-hold','hierarchical-state','not-submitted-to-assemblies','concord-not-election'])
            throw new \DomainException('Invalid accession doctrine');
        foreach($a['published_claims'] as $c)if(($c['source']??'')===''||($c['claim']??'')==='')throw new \DomainException('Invalid accession claim');
        $expected=['programme'=>'https://www.les-nationalistes.com/notre-combat/programme/','manifesto'=>'https://www.les-nationalistes.com/notre-combat/manifeste-nationaliste/'];
        $counts=['partial_proxy'=>0,'rights_review_only'=>0,'generic_engine_only'=>0,'unmapped'=>0];
        $seen=[];foreach($p['documents'] as $d){
            $id=$d['id'];if(isset($seen[$id])||($expected[$id]??null)!==$d['url']||array_column($d['points'],'point')!==range(1,25))throw new \DomainException('Invalid document index');
            $seen[$id]=true;
            foreach($d['points'] as $r){
                if(!isset($counts[$r['coverage']])||!is_bool($r['rights_review_required'])||$r['fully_implemented']!==false||!is_array($r['executable_policy_ids'])||!is_array($r['generic_modules']))throw new \DomainException('Invalid point coverage');
                $ids=$r['executable_policy_ids'];
                if($r['coverage']==='partial_proxy'){
                    if($id!=='programme'||$r['point']!==18||$ids!==['frv1-benedetti-branch-wage']||!FrenchV1Policy::isPolicy($ids[0]))throw new \DomainException('Unknown reviewed proxy');
                }elseif($ids!==[])throw new \DomainException('Unreviewed executable policy');
                foreach($r['generic_modules'] as $module)if(!preg_match('/^[A-Z][A-Za-z0-9]+$/D',$module)||!is_file(__DIR__.'/'.$module.'.php'))throw new \DomainException('Unknown generic module');
                $counts[$r['coverage']]++;
            }
        }
        return $p+['points_indexed'=>array_sum($counts),'coverage_counts'=>$counts,'fully_implemented_points'=>0,'candidate_admission_granted'=>false,
            'reference_sha'=>hash('sha256',json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE))];
    }
}
