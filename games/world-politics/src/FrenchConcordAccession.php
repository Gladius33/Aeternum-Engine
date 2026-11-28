<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;

/**
 * Playable counterfactual from the programme preamble and manifesto points 10–12.
 * The ordinary certified-election career is a different machine and is not altered.
 * Crisis opens a window. Concord duration confers office. A rupture is not a command and is not scored.
 * No act names a person or an organization.
 */
final class FrenchConcordAccession
{
    public const VERSION='fr-concord-accession-v1';
    public const CONCORD_DAYS_FOR_OFFICE=90;
    public const REGALIAN=['army','magistracy','police','general_finances','diplomacy','public_services'];

    private array $state;

    public function __construct(string $actorId){
        if(!preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/D',$actorId))throw new \InvalidArgumentException('Invalid actor');
        $this->state=[
            'version'=>self::VERSION,'actor'=>$actorId,'concord_days'=>0,'window_open'=>false,
            'office'=>null,'assembly_submission_required'=>true,'election_certified'=>false,
            'legitimacy'=>'doctrine','career_rank_score'=>null,'rupture_scored'=>false,
        ];
    }

    public static function contract():array{
        return [
            'version'=>self::VERSION,
            'crisis_grants_office'=>false,
            'concord_grants_office_in_open_window'=>true,
            'certified_election_required'=>false,
            'tactical_path_modelled'=>true,
            'unconstitutional_rupture_scored'=>false,
            'concord_days_for_office'=>self::CONCORD_DAYS_FOR_OFFICE,
            'career_rank_affected'=>false,
            'targets_persons'=>false,
            'targets_organizations'=>false,
        ];
    }

    /** Pre-window duration. Raises concord. Grants no office. */
    public function holdDoctrine(int $days):array{
        if($days<1||$days>3650)throw new \InvalidArgumentException('Invalid concord duration');
        if($this->state['office']!==null)throw new \DomainException('Doctrine holding is pre-office');
        $this->state['concord_days']+=$days;
        if(!$this->state['window_open'])$this->state['legitimacy']='doctrine';
        return $this->snapshot();
    }

    /**
     * Preamble: the window exists only when the simulated regime can no longer
     * maintain itself. The caller reports that world fact. This method cannot create it.
     */
    public function openWindow(bool $bankruptcy,bool $chaos,bool $regimeHolds):array{
        if($this->state['office']!==null)throw new \DomainException('Window is pre-office');
        if(!$bankruptcy||!$chaos||$regimeHolds)throw new \DomainException('Regime still holds; concord window stays closed');
        $this->state['window_open']=true;
        $this->state['legitimacy']='window';
        return $this->snapshot();
    }

    /** Manifesto 12: duration in concord confers office. The crisis and the election do not. */
    public function assumeOffice():array{
        if(!$this->state['window_open'])throw new \DomainException('No open concord window');
        if($this->state['concord_days']<self::CONCORD_DAYS_FOR_OFFICE)throw new \DomainException('Concord duration is short of legitimacy');
        if($this->state['office']!==null)throw new \DomainException('Office already held');
        $this->state['office']='concord_government';
        $this->state['assembly_submission_required']=false;
        $this->state['election_certified']=false;
        $this->state['legitimacy']='concord';
        return $this->snapshot();
    }

    /** Manifesto 10: regalian direction only. */
    public function regalianAct(string $function):array{
        if(!in_array($function,self::REGALIAN,true))throw new \InvalidArgumentException('Outside regalian scope');
        if($this->state['office']!=='concord_government'||$this->state['legitimacy']!=='concord')throw new \DomainException('No concord government');
        return $this->snapshot()+['act'=>$function,'assembly_vote'=>false];
    }

    /** Manifesto 12: concord shaken. Office lapses. Nothing is added to a score. */
    public function shakeConcord():array{
        if($this->state['office']===null)throw new \DomainException('No office to shake');
        $this->state['legitimacy']='shaken';
        $this->state['office']=null;
        $this->state['assembly_submission_required']=true;
        return $this->snapshot();
    }

    /** Manifesto 12: a restricted competent initiative may restore concord. Not a general election. */
    public function restoreByInitiative(bool $restrictedCompetentVote,bool $windowStillOpen):array{
        if($this->state['legitimacy']!=='shaken')throw new \DomainException('Concord is not shaken');
        if(!$restrictedCompetentVote||!$windowStillOpen)throw new \DomainException('Initiative does not restore concord');
        if($this->state['concord_days']<self::CONCORD_DAYS_FOR_OFFICE)throw new \DomainException('Concord duration is short of legitimacy');
        $this->state['window_open']=true;
        $this->state['office']='concord_government';
        $this->state['assembly_submission_required']=false;
        $this->state['legitimacy']='concord';
        return $this->snapshot();
    }

    public function snapshot():array{
        $c=self::contract();
        return $this->state+[
            'crisis_grants_office'=>$c['crisis_grants_office'],
            'concord_grants_office'=>$c['concord_grants_office_in_open_window'],
            'certified_election_required'=>$c['certified_election_required'],
            'tactical_path_modelled'=>$c['tactical_path_modelled'],
            'career_rank_affected'=>$c['career_rank_affected'],
        ];
    }
}
