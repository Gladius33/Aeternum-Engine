<?php
declare(strict_types=1);
namespace Aeternum\WorldPolitics;
require_once __DIR__.'/DiplomaticSimulation.php';

/** Created only after replaying the career ledger under its world fence.
 * No foreign actor, treaty enactment, sanction or clock authority. */
final class CareerDiplomaticPrincipal implements DiplomaticPrincipal
{
    public function __construct(private readonly \PDO $db,private readonly string $world,private readonly string $identity,private readonly bool $canRepresent){}
    public function actorId():string{return 'career-diplomacy-'.$this->identity;}
    public function allows(string $world,string $actorId,string $ability):bool{
        if(!$this->db->inTransaction()||$world!==$this->world)return false;
        if($ability==='diplomacy.read')return $actorId===$this->actorId();
        return $this->canRepresent&&$actorId==='state_fr'&&in_array($ability,['diplomacy.propose','diplomacy.respond'],true);
    }
}
