<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/PdoInstitutionalStore.php';

/** One current managed DE executive slot; no clerk, clock or other country grants. */
final class GermanBudgetPlayerPrincipal implements InstitutionalActorAuthorizer
{
    public function __construct(private readonly \PDO $db,private readonly AlphaSession $session,
        private readonly string $world,private readonly int $generation){}
    public function actorId():string{return 'de-budget-'.$this->session->id.'-g'.$this->generation;}
    public function allows(string $world,string $country,string $ability):bool{
        if(!$this->db->inTransaction()||$world!==$this->world||$country!=='DE'
            ||!in_array($ability,['read_institutions','legislation_draft'],true)
            ||!$this->session->active()||$this->session->role($world)===null)return false;
        $q=$this->db->prepare("SELECT 1 FROM wp_universe_slots WHERE world_id=? AND country_code='DE' AND account_id=? AND generation=? AND closed_on IS NULL FOR UPDATE");
        $q->execute([$world,$this->session->id,$this->generation]);return $q->fetchColumn()!==false;
    }
    public function roleFor(string $world,string $country,string $action):string{
        if($action!=='legislation_draft'||!$this->allows($world,$country,$action))throw new \DomainException('Federal executive grant missing');
        return 'federal_government';
    }
}
