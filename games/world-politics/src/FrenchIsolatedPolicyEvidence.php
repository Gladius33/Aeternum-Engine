<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/WageFloorRegime.php';

/** Historical test evidence. A selected-file match does not certify all
 * dependencies, the current world, or the complete political programme. */
final class FrenchIsolatedPolicyEvidence
{
    public static function report():array{
        $r=json_decode(file_get_contents(__DIR__.'/../data/fr-isolated-policy-evidence-v1.json'),true,32,JSON_THROW_ON_ERROR);
        if($r['schema']!=='fr-isolated-policy-evidence-v1'||$r['policy_id']!==WageFloorRegime::POLICY||$r['source_point']!=='programme:18'
            ||$r['days']!==365||$r['post_activation_days']!==318||$r['arms']!==['control','adopted','rejected']
            ||$r['rejected_equals_control']!==true||$r['pre_activation_equal']!==true||$r['full_programme_certified']!==false
            ||count($r['selected_file_pins'])!==21||count($r['days_with_differences'])!==12)
            throw new \DomainException('Invalid historical test evidence');
        foreach(['run_id','job_id','artifact_id'] as $k)if(!preg_match('/^[0-9]+$/D',$r[$k]))throw new \DomainException('Invalid test reference');
        foreach(['tested_commit','test_blob'] as $k)if(!preg_match('/^[0-9a-f]{40}$/D',$r[$k]))throw new \DomainException('Invalid test revision');
        foreach($r['days_with_differences'] as $n)if(!is_int($n)||$n<0||$n>$r['post_activation_days'])throw new \DomainException('Invalid difference count');
        $changed=[];
        foreach($r['selected_file_pins'] as $path=>$sha){
            if(!preg_match('~^(src|data)/[a-zA-Z0-9_.-]+\.(php|json)$~D',$path)||!preg_match('/^[a-f0-9]{40}$/D',$sha))throw new \DomainException('Invalid selected file pin');
            $file=__DIR__.'/../'.$path;
            $bytes=is_file($file)?file_get_contents($file):false;
            if($bytes===false||sha1('blob '.strlen($bytes)."\0".$bytes)!==$sha)$changed[]=$path;
        }
        return $r+['classification'=>'historical_isolated_fictional_counterfactual','selected_files_match'=>$changed===[],
            'changed_or_missing_selected_files'=>$changed,'all_dependencies_certified'=>false,'current_world_certified'=>false,
            'causal_scope'=>'partial_wage_proxy_only','candidate_admission_granted'=>false];
    }
}
