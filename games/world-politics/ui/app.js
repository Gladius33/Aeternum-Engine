'use strict';
const $=id=>document.getElementById(id);
let token=null, world=null, universe=null, page=1, busy=false, internationalMode=false, internationalNo=null, internationalPage=1, frenchV1=true;
const apiBase='/api/v1';
const labels={president:'Président','prime-minister':'Premier ministre',economy:'Économie',education:'Éducation',health:'Santé',justice:'Justice',interior:'Intérieur',defence:'Défense',foreign_affairs:'Affaires étrangères'};
const errText={401:'Session expirée ou identifiants incorrects.',403:'Accès refusé.',404:'Fonction ou univers indisponible.',409:'État modifié, action incompatible ou indisponible. Actualisez avant de réessayer.',422:'Paramètres invalides.',429:'Trop de requêtes.',503:'Service indisponible.'};
function el(tag,text){const n=document.createElement(tag);if(text!==undefined)n.textContent=String(text);return n;}
function say(s){$('status').textContent=s;}
function clear(n){n.replaceChildren();}
function line(n,k,v){const p=el('p');p.append(el('strong',k+' : '),el('span',v??'Non disponible'));n.append(p);}
function option(n,v,t){const o=el('option',t);o.value=v;n.append(o);}
function button(n,label,fn){const b=el('button',label);b.type='button';b.disabled=busy;b.addEventListener('click',()=>run(fn));n.append(b);return b;}
function select(n,label,choices){const l=el('label',label);const s=el('select');for(const [v,t] of choices)option(s,v,t);l.append(s);n.append(l);return s;}
function key(){const b=new Uint8Array(16);crypto.getRandomValues(b);return Array.from(b,x=>x.toString(16).padStart(2,'0')).join('');}
async function request(path,method='GET',body,etag){
 const h={Accept:'application/json'};if(token)h.Authorization='Bearer '+token;
 if(body!==undefined){h['Content-Type']='application/json';h['Idempotency-Key']=key();}
 if(etag)h['If-Match']=etag;
 const response=await fetch(apiBase+path,{method,headers:h,body:body===undefined?undefined:JSON.stringify(body),cache:'no-store',credentials:'omit'});
 if(!response.ok){if(response.status===401&&token)reset();throw Error(errText[response.status]||'Erreur HTTP '+response.status);}
 return response.json();
}
function reset(){token=null;world=null;universe=null;page=1;internationalMode=false;internationalNo=null;internationalPage=1;$('international-lobby').hidden=true;$('international-dashboard').hidden=true;$('game').hidden=true;$('auth').hidden=false;$('dashboard').hidden=true;$('lobby').hidden=false;for(const id of ['career','offices','cabinet','economy','policies','propose','laws','submit-bill','ranking','global-competition','career-diplomacy','french-procedures','worlds','countries','international-own','international-actions','international-diplomacy','international-incoming','international-history','international-observations','international-trade','international-roster','international-ranking','international-worlds','international-choice','international-country'])clear($(id));}
async function run(fn){if(busy)return;busy=true;document.querySelectorAll('button').forEach(b=>b.disabled=true);try{await fn();}catch(e){say(e.message||'Erreur de communication.');}finally{busy=false;document.querySelectorAll('button').forEach(b=>b.disabled=false);}}
async function login(register=false){const username=$('username').value,password=$('password').value;if(register)await request('/accounts','POST',{username,password,invite:$('invite').value});const r=await request('/sessions','POST',{username,password});token=r.access_token;$('password').value='';$('invite').value='';$('auth').hidden=true;$('game').hidden=false;await lobby();}
$('auth-form').addEventListener('submit',e=>{e.preventDefault();run(()=>login());});
$('register').addEventListener('click',()=>run(()=>login(true)));
$('logout').addEventListener('click',()=>run(async()=>{try{await request('/session','DELETE');}finally{reset();say('Déconnecté.');}}));
$('lobby-btn').addEventListener('click',()=>run(lobby));
$('refresh').addEventListener('click',()=>run(()=>internationalMode?(internationalNo?internationalDashboard():internationalLobby()):(world?dashboard():lobby())));
$('previous-worlds').addEventListener('click',()=>run(async()=>{page=Math.max(1,page-1);await lobby();}));
$('next-worlds').addEventListener('click',()=>run(async()=>{page++;await lobby();}));
$('identity').addEventListener('change',()=>{$('fiction').hidden=Boolean($('identity').value);});
async function lobby(){internationalMode=false;internationalNo=null;$('international-lobby').hidden=true;$('international-dashboard').hidden=true;world=null;universe=null;$('dashboard').hidden=true;$('lobby').hidden=false;
 const [d,c,o]=await Promise.all([request('/career-worlds/public/'+page),request('/career-worlds/capabilities'),request('/candidate-options')]);
 frenchV1=c.release_profile==='fr-v1';$('international-btn').hidden=frenchV1;$('release-label').textContent=frenchV1?'V1 France · développement':'Alpha internationale interne';
 clear($('worlds'));clear($('world-choice'));option($('world-choice'),'','Choix automatique');
 for(const u of d.universes){const p=el('div');p.className='entry';p.append(el('span','Univers '+u.universe_no+' · '+u.committed_day+' · '+u.member_count+'/'+u.capacity));if(u.is_member)button(p,'Ouvrir',async()=>{world=u.world_id;universe=u.universe_no;await dashboard();});else if(u.joinable)option($('world-choice'),u.world_id,'Univers '+u.universe_no);$('worlds').append(p);}
 if(!d.universes.length)$('worlds').append(el('p','Aucun univers sur cette page.'));
 clear($('identity'));option($('identity'),'','Personnage fictif');for(const p of o.provisional_programme_choices||[])if(!frenchV1&&p.playable)option($('identity'),p.reference_id||p.id,p.name+' — édition provisoire, programme incomplet');for(const p of o.candidate_directory_2027||[]){if(p.playable)option($('identity'),p.reference_id,p.name);else{const x=el('option',p.name+' — Programme encore non disponible');x.disabled=true;$('identity').append(x);}}
 $('fiction').hidden=false;clear($('objectives'));for(const p of c.fictional_objectives)option($('objectives'),p.id,p.id);
 const review=$('programme-review');clear(review);
 const audit=o.movement_document_review;
 if(audit){
  line(review,'Couverture documentaire',audit.points_indexed+' points indexés ; '+audit.fully_implemented_points+' intégralement vérifiés');
  line(review,'Accession','Crise documentaire distincte du mandat certifié ; aucune accession automatique.');
  const names={partial_proxy:'Modèle partiel',rights_review_only:'Contrôle des droits requis',generic_engine_only:'Moteur générique uniquement',unmapped:'Non modélisé'};
  for(const doc of audit.documents){
   const section=el('details');section.append(el('summary',doc.id==='programme'?'Programme — 25 points':'Manifeste — 25 points'));
   for(const p of doc.points)line(section,String(p.point)+' · '+p.domain,names[p.coverage]||'Non vérifié');
   review.append(section);
  }
 }
 clear($('countries'));for(const p of c.countries)line($('countries'),p.code,p.public_economic_career?'Carrière politique et économique':frenchV1?'Non jouable — simulation / référence':p.isolated_institutions?'Institutions isolées':'Référence documentaire');
 say('Univers publics — page '+page+'.');
}
$('join').addEventListener('submit',e=>{e.preventDefault();run(async()=>{
 const body={};if($('world-choice').value)body.world_id=$('world-choice').value;
 if($('identity').value)body.reference_id=$('identity').value;
 else{const ids=Array.from($('objectives').selectedOptions,o=>o.value);if(ids.length>15)throw Error('15 objectifs maximum.');const name=$('fiction-name').value.trim();if(!name)throw Error('Le nom est requis.');body.fictional={name,measure_ids:ids};}
 const r=await request('/career-worlds/join','POST',body);world=r.world_id;universe=r.universe_no;await dashboard();
});});
const prefix=()=>'/career-worlds/'+encodeURIComponent(world);
function officeName(x){return labels[x]||x;}
function cabinetAction(kind,mandate,target=null,portfolio=null,proposal=null){return request(prefix()+'/cabinet','POST',{kind,mandate:mandate.id,generation:mandate.generation,target,portfolio,proposal}).then(dashboard);}
async function dashboard(){const path=prefix();const [c,e,i,ch]=await Promise.all([request(path+'/career'),request(path+'/economy'),request(path+'/institutions'),request(path+'/characters')]);
 if(c.day!==e.day||i.state.day!==c.day||ch.day!==c.day)throw Error('Un nouveau jour a été publié. Actualisez.');
 $('dashboard').hidden=false;$('lobby').hidden=true;$('world-title').textContent='Univers '+universe+' · '+c.day;
 for(const id of ['career','offices','cabinet','economy','policies','propose','laws','submit-bill'])clear($(id));
 line($('career'),'Personnage',c.career?.identity?.name||c.career?.fictional_profile?.name||c.career?.character);
 line($('career'),'Mandats',c.mandates.map(m=>officeName(m.office)).join(', ')||'Aucun mandat');
 const activity=c.campaign_activity;
 if(activity){
  const names={programme_review:'Travail sur le programme',public_meeting:'Réunion publique simulée',debate:'Débat politique simulé',constituency_work:'Travail de terrain simulé'};
  line($('career'),'Influence électorale relative simulée',(activity.support_modifier_bps/100).toFixed(2)+' %');
  line($('career'),'Règle','Une activité tous les '+activity.cooldown_days+' jours ; effet dégressif sur '+activity.decay_days+' jours');
  for(const [at,a] of Object.entries(activity.recent||{}).reverse())line($('career'),at+' · '+(names[a.kind]||a.kind),(a.points_bps/100).toFixed(2)+' % avant décroissance');
  if(activity.can_act){
   const kind=select($('career'),'Activité politique',activity.activity_types.map(k=>[k,names[k]||k]));
   button($('career'),'Effectuer cette activité',async()=>{await request(path+'/campaign-activity','POST',{kind:kind.value});await dashboard();});
  }else line($('career'),'Prochaine activité disponible',activity.next_available_day);
 }
 const election=c.assembly_election;
 if(election){
  line($('career'),'Prochain scrutin législatif simulé',election.election_day);line($('career'),'Clôture des candidatures',election.candidacy_deadline);
  if(election.own_candidacy)line($('career'),'Votre circonscription fictive',election.own_candidacy.seat);
  if(election.can_declare){
   const input=el('input');input.type='number';input.min='1';input.max='577';input.step='1';input.value=election.own_candidacy?.seat||1;
   const l=el('label','Circonscription simulée (1 à 577)');l.append(input);$('career').append(l);
   button($('career'),'Déclarer ou modifier ma candidature',async()=>{const seat=Number(input.value);if(!Number.isInteger(seat)||seat<1||seat>577)throw Error('Circonscription invalide.');await request(path+'/assembly-candidacy','POST',{seat,election_day:election.election_day});await dashboard();});
  }
 }
 const senate=c.senate_election;
 if(senate){
  line($('career'),'Renouvellement sénatorial simulé',senate.election_day+' · série '+senate.series);
  line($('career'),'Clôture des candidatures sénatoriales',senate.candidacy_deadline);
  if(senate.own_candidacy)line($('career'),'Votre siège sénatorial fictif',senate.own_candidacy.seat);
  if(senate.can_declare){
   const input=el('input');input.type='number';input.min=String(senate.min);input.max=String(senate.max);input.step='1';input.value=senate.own_candidacy?.seat||senate.min;
   const l=el('label','Siège fictif de la série ('+senate.min+' à '+senate.max+')');l.append(input);$('career').append(l);
   button($('career'),'Déclarer ma candidature au Sénat',async()=>{const seat=Number(input.value);if(!Number.isInteger(seat)||seat<senate.min||seat>senate.max)throw Error('Siège hors série.');await request(path+'/senate-candidacy','POST',{seat,election_day:senate.election_day});await dashboard();});
  }
 }
 if(c.parliament_resignation_enabled)for(const m of c.mandates.filter(x=>x.powers.includes('assembly.vote')||x.powers.includes('senate.vote')))
  button($('career'),'Démissionner : '+officeName(m.office),async()=>{if(confirm('Abandonner définitivement ce mandat ?')){await request(path+'/parliament-resignation','POST',{mandate:m.id,generation:m.generation});await dashboard();}});
 line($('career'),'Régime',c.institution.regime);line($('career'),'Gouvernement',c.institution.government);line($('career'),'Autonomie',c.cabinet_autonomy);
 for(const o of c.occupied_offices)line($('offices'),officeName(o.office),o.identity?.name||'Personnage fictif');
 const own=(ability)=>c.mandates.find(m=>m.powers.includes(ability));
 const pres=own('president.request_appointment'),pm=own('government.coordinate');
 const available=(c.appointment_candidates||[]).filter(x=>x.offices.length===0).map(x=>[x.career_id,x.name+' ('+x.controller+')']);
 if(pres&&!c.occupied_offices.some(o=>o.office==='prime-minister')&&available.length){const s=select($('cabinet'),'Nommer un Premier ministre',available);button($('cabinet'),'Nommer',()=>cabinetAction('appoint_pm',pres,s.value));}
 if(pm){if(available.length){const s=select($('cabinet'),'Ministre proposé',available);const p=select($('cabinet'),'Portefeuille',Object.keys(labels).filter(k=>!['president','prime-minister'].includes(k)).map(k=>[k,labels[k]]));button($('cabinet'),'Proposer la nomination',()=>cabinetAction('propose_minister',pm,s.value,p.value));}button($('cabinet'),'Présenter la démission',async()=>{if(confirm('Présenter la démission du gouvernement ?'))await cabinetAction('resign_pm',pm);});}
 if(pres)for(const p of c.appointment_proposals)button($('cabinet'),'Confirmer '+p.portfolio+' — '+((c.appointment_candidates||[]).find(a=>a.career_id===p.target)?.name||p.target),()=>cabinetAction('confirm_minister',pres,null,null,p.id));
 const euros=new Intl.NumberFormat('fr-FR',{style:'currency',currency:'EUR',maximumFractionDigits:0});
 const d=e.domestic.state,last=d.days.at(-1);
 const audit=e.programme_impact_audit;
 if(audit){
  const section=el('details');section.append(el('summary','Audit de couverture et conséquences — '+audit.points_reported+' points'));
  line(section,'Jour observé',audit.day);line(section,'Dernier événement institutionnel enregistré',audit.institutional_event_day);
  line(section,'Limite','Indicateurs communs, aucune causalité spécifique déduite et aucune admission de candidat.');
  const proof=audit.historical_partial_counterfactual;
  if(proof){
   line(section,'Test historique isolé',proof.days+' jours ; '+proof.post_activation_days+' après activation ; rejet identique au témoin.');
   line(section,'Empreintes sélectionnées',proof.selected_files_match?'Correspondance des fichiers sélectionnés':'Fichiers modifiés ou absents : nouveau test requis.');
   line(section,'Périmètre','Réforme salariale partielle uniquement ; aucune certification du monde actuel ni des 50 points.');
  }
  const states={no_executable_mapping:'Pas de mesure exécutable validée',partial_proxy_active:'Mesure partielle active',not_proposed:'Non proposée',pending_legal_authorization:'Autorisation en attente',authorized_not_active:'Autorisée, non active'};
  const keys={constitution:'Révision constitutionnelle',assembly:'Assemblée',government:'Gouvernement',deputy_count:'Députés actifs',currency:'Devise',cash:'Trésorerie (centimes)',public_revenue:'Recettes (centimes)',public_expense:'Dépenses (centimes)',worker_pressure:'Pression actifs',retired_pressure:'Pression retraités',gdp:'PIB réel (centimes)',debt:'Dette (centimes)',interest:'Intérêts (centimes)',price_index:'Indice des prix',unemployment:'Chômage (points de base)',population:'Population',service_funding:'Financement des services (pb)',health_unserved:'Demande hospitalière non satisfaite',school_unserved:'Élèves non servis',pensions:'Retraités (proxy)',wage_regime:'Régime salarial',wage_floor:'Minimum net (centimes)',firm_capacity:'Capacité des entreprises (pb)',industrial_investment:'Investissement industriel (centimes)',public_equity:'Participations publiques (centimes)',finance_bills:'Projets de finances',defense_budget_bills:'Projets défense',social_budget_bills:'Projets sociaux',foreign_replies:'Réponses étrangères aux propositions françaises',foreign_pending:'Propositions en attente',eu_decisions:'Décisions européennes',trade_effective:'Restrictions commerciales actives'};
  for(const d of ['programme','manifesto']){
   const sub=el('details');sub.append(el('summary',d==='programme'?'Programme : 25 points':'Manifeste : 25 points'));
   for(const p of audit.points.filter(x=>x.document===d)){
    const item=el('details');item.append(el('summary',p.point+' · '+p.domain+' — '+(states[p.implementation_state]||'Non vérifié')));
    if(p.rights_review_required)line(item,'Contrôle','Examen indépendant des droits et de la Constitution requis.');
    for(const k of p.indicators)line(item,keys[k]||k,typeof audit.indicators[k]==='number'?audit.indicators[k].toLocaleString('fr-FR'):audit.indicators[k]);
    for(const k of p.missing_indicators)line(item,keys[k]||k,'Non simulé / non disponible');
    sub.append(item);
   }
   section.append(sub);
  }
  $('economy').append(section);
 }
 const fq=e.fiscal_qualification;
 if(fq){
  const a=fq.historical_apu_2025,ss=fq.historical_social_2025.consolidated_robss_fsv;
  line($('economy'),'Références historiques 2025','Recettes publiques '+(a.revenue/10).toLocaleString('fr-FR')+' Md€ ; déficit '+(a.deficit/10).toLocaleString('fr-FR')+' Md€.');
  line($('economy'),'Sécurité sociale (ROBSS + FSV)','Solde historique '+(ss.balance_million_eur/1000).toLocaleString('fr-FR')+' Md€ ; non additionné aux comptes publics.');
  for(const x of fq.social_scenario_delta_by_year)line($('economy'),'LFSS '+x.year+' : écart cumulé de solde',euros.format(x.balance_delta_minor/100));
  line($('economy'),'Fiscalité','Barème historique et diagnostics ; coefficients de comportement non calibrés.');
 }
 for(const x of Object.values(e.economy.state.eu_trade_decisions||{}))line($('economy'),'Décision commerciale européenne '+x.target,x.status+' · '+x.day+' (scénario fictif)');
 line($('economy'),'Trésorerie',Number.isFinite(d.balance)?euros.format(d.balance/100):'Non disponible');
 if(last?.treasury){line($('economy'),'Dette publique simulée',euros.format(last.treasury.debt/100));line($('economy'),'Intérêts du jour',euros.format(last.treasury.interest/100));}
 if(last?.ukraine_aid){const a=last.ukraine_aid;line($('economy'),'Aide discrétionnaire à l’Ukraine',(a.discretionary_rate_bps/100).toFixed(0)+' %');line($('economy'),'Économies cumulées projetées',euros.format(a.cumulative_planned_savings_minor/100));}
 if(c.french_procedures&&pm){
  const aid=select($('economy'),'Nouveaux engagements bilatéraux discrétionnaires',[['ukraine-aid-stop','Suspendre'],['ukraine-aid-reduce','Réduire de moitié'],['ukraine-aid-maintain','Maintenir'],['ukraine-aid-increase','Augmenter de 50 %'],['ukraine-aid-resume','Reprendre']]);
  button($('economy'),'Décider de l’aide discrétionnaire',async()=>{if(!confirm('Les obligations antérieures et européennes restent inchangées. Confirmer ?'))return;await request(path+'/discretionary-aid','POST',{mandate:pm.id,generation:pm.generation,action:aid.value},e.domestic.etag);await dashboard();});
 }
 renderFrenchProcedures(c,i,own,path,euros);
if(last?.macro){line($('economy'),'Chômage',last.macro.unemployment_bps===undefined?'Non disponible':(last.macro.unemployment_bps/100).toFixed(2)+' %');line($('economy'),'Production réelle (base 100)',last.macro.real_output_index_bps===undefined?'Non disponible':(last.macro.real_output_index_bps/100).toFixed(2));}
 for(const s of e.score_preview?.series||[]){line($('economy'),'Score provisoire',s.score);line($('economy'),'Jours au pouvoir',s.tenure_days);}
 for(const [id,p] of Object.entries(d.policies))line($('policies'),id,p.authorized_on?'Autorisé le '+p.authorized_on+' · effet '+p.effective_on:'Proposé · effet prévu '+p.effective_on+' · non autorisé');
 const opts=ch.fictional_objective_options.filter(p=>!Object.hasOwn(d.policies,p.id)&&(pm||(p.portfolio&&own('ministry.'+p.portfolio+'.propose'))));
 if(opts.length){const s=select($('propose'),'Mesure',opts.map(x=>[x.id,x.id]));const dt=el('input');dt.type='date';const date=new Date(c.day+'T00:00:00Z');date.setUTCDate(date.getUTCDate()+220);dt.value=date.toISOString().slice(0,10);const l=el('label','Date d’effet proposée');l.append(dt);$('propose').append(l);button($('propose'),'Déposer',async()=>{const p=opts.find(x=>x.id===s.value),m=pm||own('ministry.'+p.portfolio+'.propose');await request(path+'/policy-proposals','POST',{mandate:m.id,generation:m.generation,policy_id:p.id,effective_day:dt.value},e.domestic.etag);await dashboard();});}
 for(const b of Object.values(i.state.legislation?.bills||{})){
  line($('laws'),b.policy_id,b.status+' · '+(b.effect_on||'Date non fixée'));
  const ch=b.next_chamber,m=ch==='assembly'?own('assembly.vote'):ch==='senate'?own('senate.vote'):null;
  if(i.state.legislation.career_ordinary==='career-ordinary-v2'&&m&&b.status==='navette'&&b.readings[ch]===0&&(ch!=='senate'||b.last_votes.assembly?.vote?.passed)){
   const prior=(c.own_ordinary_votes||[]).find(v=>v.bill===b.id&&v.mandate===m.id);
   if(prior)line($('laws'),'Votre vote',prior.choice);
   else{const choice=select($('laws'),'Vote '+(ch==='assembly'?'Assemblée':'Sénat'),[['yes','Pour'],['no','Contre'],['abstain','Abstention']]);button($('laws'),'Enregistrer mon vote',async()=>{if(!confirm('Confirmer ce vote définitif ?'))return;await request(path+'/ordinary-votes','POST',{bill:b.id,chamber:ch,text_sha:b.texts.standard,mandate:m.id,generation:m.generation,choice:choice.value});await dashboard();});}
  }
 }
 for(const b of Object.values(i.state.bills||{}))line($('laws'),b.title||b.id,b.status);
 const mp=pm||own('assembly.propose')||own('senate.propose');if(mp){const input=el('input');input.maxLength=120;input.placeholder='Titre du texte';$('submit-bill').append(input);button($('submit-bill'),'Soumettre un texte',async()=>{await request(path+'/bills','POST',{mandate:mp.id,generation:mp.generation,title:input.value},i.etag);await dashboard();});}
 await careerDiplomacy(c);await cohorts();say('État publié au '+c.day+'.');
}
function renderFrenchProcedures(c,i,own,path,euros){
 const panel=$('french-procedures');clear(panel);const v=c.french_procedures;
 if(!v){line(panel,'Édition','Ancienne sauvegarde : procédures supplémentaires non activées.');return;}
 const pres=own('president.request_dissolution'),revPres=own('president.request_revision'),pm=own('government.coordinate'),dep=own('assembly.vote'),sen=own('senate.vote');
 const act=(m,kind,value=null)=>request(path+'/constitutional-actions','POST',{kind,mandate:m.id,generation:m.generation,value}).then(dashboard);
 const d=v.dissolution;
 line(panel,'Assemblée nationale',c.institution.assembly==='dissolved'?'Dissoute':'En fonctions');
 line(panel,'Prochaine élection',v.next_assembly);
 line(panel,'Mandats présidentiels',v.rules.term_limit===null?'Limite supprimée après révision':v.rules.term_limit+' mandats consécutifs');
 line(panel,'Durée du prochain mandat',v.rules.next_term_years+' ans');
 if(d)line(panel,'Dissolution',d.status+' · '+d.requested_on);
 if(pres&&c.institution.assembly==='active'){
  if(!d||!['requested','consulted'].includes(d.status))button(panel,'Demander les consultations préalables à la dissolution',()=>act(pres,'request_dissolution'));
  else if(d.mandate===pres.id){
   if(d.status==='consulted')button(panel,'Prononcer la dissolution',async()=>{if(confirm('Mettre fin aux mandats des députés et convoquer des élections anticipées ?'))await act(pres,'confirm_dissolution');});
   button(panel,'Abandonner la demande',()=>act(pres,'cancel_dissolution'));
  }
 }
 if(v.caretaker)line(panel,'Gouvernement démissionnaire','Affaires courantes uniquement depuis le '+v.caretaker.started_on+' ; aucun nouveau pouvoir politique pour les mandats sortants.');
 const support=v.parliamentary_support;
 if(support?.pm_mandate){
  line(panel,'Déclarations de soutien parlementaire',support.counts.support+' soutien(s) · '+support.counts.oppose+' opposition(s) · déclarations non contraignantes, sans extrapolation aux sièges non représentés.');
  if(dep&&c.institution.assembly==='active'){const sp=select(panel,'Position à l’égard du gouvernement',[['support','Soutien'],['oppose','Opposition'],['withdraw','Retirer la position']]);button(panel,'Déclarer la position',()=>act(dep,'declare_support',sp.value));}
 }
 const coalition=v.coalition;
 if(coalition?.pm_mandate){
  const priorities={'budget':'Budget','public-services':'Services publics','employment':'Emploi','institutional-reform':'Réforme institutionnelle'};
  if(pm&&coalition.targets.length){const target=select(panel,'Député à consulter',coalition.targets.map(x=>[x.office,officeName(x.office)]));const priority=select(panel,'Priorité négociée',coalition.priorities.map(x=>[x,priorities[x]]));button(panel,'Proposer un accord de soutien',()=>act(pm,'offer_coalition',target.value+'|'+priority.value));}
  for(const o of coalition.offers){
   line(panel,'Accord '+officeName(o.office),(priorities[o.priority]||o.priority)+' · '+o.status);
   if(dep&&o.deputy===dep.id&&o.status==='pending'){button(panel,'Accepter l’accord',()=>act(dep,'accept_coalition',o.id));button(panel,'Refuser l’accord',()=>act(dep,'decline_coalition',o.id));}
   const party=pm?.id===o.pm?pm:dep?.id===o.deputy?dep:null;
   if(party&&['pending','accepted'].includes(o.status))button(panel,'Retirer l’accord',()=>act(party,'withdraw_coalition',o.id));
  }
 }
 const confidence=v.confidence;
 if(confidence)line(panel,'Confiance (49.1)',confidence.status+' · '+confidence.resolve_on);
 if(own('government.request_confidence')&&v.session&&c.institution.assembly==='active'&&!v.pending_motion&&confidence?.status!=='pending')button(panel,'Poser la question de confiance',()=>act(own('government.request_confidence'),'request_confidence'));
 if(dep&&confidence?.status==='pending'&&!Object.hasOwn(confidence.votes,dep.id)){const cv=select(panel,'Vote de confiance',[['yes','Pour'],['no','Contre'],['abstain','Abstention']]);button(panel,'Voter la confiance',()=>act(dep,'vote_confidence',cv.value));}
 if(own('government.present_resignation')&&!v.pending_motion&&confidence?.status!=='pending')button(panel,'Présenter la démission du gouvernement',async()=>{if(confirm('Mettre fin aux mandats du gouvernement ?'))await act(own('government.present_resignation'),'present_resignation');});
 const motion=v.pending_motion;
 if(motion)line(panel,'Responsabilité du gouvernement',motion.status+' · échéance '+motion.resolve_on);
 if(dep&&v.session&&c.institution.assembly==='active'&&(!motion||motion.status==='await_motion'))button(panel,'Déposer une motion de censure',()=>act(dep,'file_censure'));
 if(dep&&motion?.status==='filed'&&!Object.hasOwn(motion.votes,dep.id)){
  const choice=select(panel,'Vote de censure',[['yes','Pour'],['no','Contre'],['abstain','Abstention']]);button(panel,'Voter la motion',()=>act(dep,'vote_censure',choice.value));
 }
 if(pm&&v.session&&!motion&&!Object.hasOwn(v.engaged_sessions,v.session.id)&&c.institution.assembly==='active'){
  const bills=Object.values(i.state.legislation?.bills||{}).filter(b=>b.status==='navette'&&b.next_chamber==='assembly'&&b.readings.assembly===0&&((Date.parse(c.day)-Date.parse(b.filed_on))/86400000)>=42);
  if(bills.length){const b=select(panel,'Texte ordinaire éligible au 49.3',bills.map(b=>[b.id,b.policy_id]));button(panel,'Engager la responsabilité du gouvernement',()=>act(pm,'engage_49_3',b.value));}
 }
 for(const m of v.recent_motions.filter(m=>m.resolved_on))line(panel,'Motion du '+(m.filed_on||m.engaged_on),m.status+' · '+(m.votes_for??'Non votée')+' voix favorables');
 const r=v.revision;
 if(r)line(panel,'Révision constitutionnelle',r.template+' · '+r.stage+' · '+r.next_on);
 const initiator=pm||dep||sen;
 if(initiator&&(!r||['rejected','effective','withdrawn'].includes(r.stage))){
  const choice=select(panel,'Révision constitutionnelle',[['remove-presidential-term-limit','Supprimer la limite des mandats consécutifs'],['presidential-seven-year-referendum','Septennat pour le prochain mandat']]);
  button(panel,'Engager la procédure de l’article 89',()=>act(initiator,'request_revision',choice.value));
 }
 if(revPres&&r?.stage==='await_president')button(panel,'Déposer le projet proposé par le Premier ministre',()=>act(revPres,'approve_revision'));
 if(revPres&&r?.stage==='await_referendum')button(panel,'Soumettre le texte au référendum',()=>act(revPres,'choose_referendum'));
 if(revPres&&v.congress_available)button(panel,'Soumettre le projet au Congrès',()=>act(revPres,'choose_congress'));
 const cm=dep||sen;
 if(cm&&r?.stage==='congress'&&!Object.hasOwn(r.congress_votes,cm.id)){const cv=select(panel,'Vote du Congrès',[['yes','Pour'],['no','Contre'],['abstain','Abstention']]);button(panel,'Voter au Congrès',()=>act(cm,'vote_congress',cv.value));}
 const member=r?.stage==='assembly'?dep:r?.stage==='senate'?sen:null;
 if(member&&!Object.hasOwn(r.votes,member.id)){
  const choice=select(panel,'Vote constitutionnel',[['yes','Pour'],['no','Contre'],['abstain','Abstention']]);button(panel,'Voter le texte identique',()=>act(member,'vote_revision',choice.value));
 }
 const finance=v.finance;
 if(finance){
  line(panel,'Budget annuel','Catalogue limité de variations de crédits, scénario non calibré. Le budget hérité reste le socle en l’absence de loi.');
  if(pm&&finance.options.length){const b=select(panel,'Projet de loi de finances',finance.options.map(x=>[x.id,x.id+' · recettes '+euros.format(x.daily_revenue_delta_minor*x.duration_days/100)+' · dépenses '+euros.format(x.daily_expense_delta_minor*x.duration_days/100)]));button(panel,'Déposer le projet de budget',()=>act(pm,'file_budget',b.value));}
  if(finance.social_finance_enabled){
   line(panel,'Financement de la Sécurité sociale','Projets séparés, hypothèses de recettes et dépenses consolidées, non assimilées à un barème individuel.');
   if(pm&&finance.social_options.length){const b=select(panel,'Projet de LFSS',finance.social_options.map(x=>[x.id,x.id+' · recettes '+euros.format(x.daily_revenue_delta_minor*x.duration_days/100)+' · dépenses '+euros.format(x.daily_expense_delta_minor*x.duration_days/100)]));button(panel,'Déposer le projet de LFSS',()=>act(pm,'file_social_budget',b.value));}
   const sf=finance.social_flow,sm=sf?.stage==='senate'?sen:['assembly','final'].includes(sf?.stage)?dep:null;
   if(sf)line(panel,'Étape LFSS',sf.stage+' · '+sf.next_on);
   if(sm&&!Object.hasOwn(sf.votes[sf.stage]||{},sm.id)){const sv=select(panel,'Vote LFSS',[['yes','Pour'],['no','Contre'],['abstain','Abstention']]);button(panel,'Voter la LFSS',()=>act(sm,'vote_social_budget',sv.value));}
  }
  for(const b of finance.bills)line(panel,b.policy_id,b.status+' · '+(b.effective_on||'Non applicable'));
  const flow=finance.flow, m=flow?.stage==='senate'?sen:['assembly','final'].includes(flow?.stage)?dep:null;
  if(flow)line(panel,'Étape budgétaire',flow.stage+' · '+flow.next_on);
  if(m&&!Object.hasOwn(flow.votes[flow.stage]||{},m.id)){const vote=select(panel,'Vote budgétaire',[['yes','Pour'],['no','Contre'],['abstain','Abstention']]);button(panel,'Voter le budget',()=>act(m,'vote_budget',vote.value));}
 }
 line(panel,'Modélisation','Consultations et votes fictifs ; délais arrondis au jour ; aucune prévision réelle.');
}
async function careerDiplomacy(c){
 const panel=$('career-diplomacy');clear(panel);
 const d=await request(prefix()+'/diplomacy');
 if(d.day!==c.day){line(panel,'Actualisation','Un nouveau jour a été publié.');return;}
 if(!d.enabled){line(panel,'Diplomatie','Non activée dans cette ancienne édition de sauvegarde.');return;}
 line(panel,'Périmètre','Les partenaires étrangers sont simulés. Les accords de principe ne valent pas ratification.');
 if(d.mandates.length){
  const m=select(panel,'Mandat de représentation',d.mandates.map(x=>[x.id,officeName(x.office)]));
  const target=select(panel,'Interlocuteur',d.targets.map(x=>[x.id,x.label]));
  const actions={dialogue:'Dialogue',humanitarian_assistance:'Aide humanitaire',trade_cooperation:'Coopération commerciale',treaty_proposal:'Proposition de traité',express_support:'Soutien',express_opposition:'Opposition'};
  const action=select(panel,'Action',d.actions.map(x=>[x,actions[x]||x]));
  const auth=()=>({mandate:m.value,generation:d.mandates.find(x=>x.id===m.value).generation});
  button(panel,'Envoyer une proposition',async()=>{await request(prefix()+'/diplomacy','POST',{kind:'propose',...auth(),to:target.value,action:action.value},d.etag);await dashboard();});
  for(const p of d.offers.filter(p=>p.to==='state_fr'&&p.status==='pending_response')){
   line(panel,'Proposition reçue',p.from+' · '+p.action);
   for(const accepted of [true,false])button(panel,accepted?'Accepter en principe':'Refuser',async()=>{await request(prefix()+'/diplomacy','POST',{kind:'respond',...auth(),proposal_id:p.id,accepted},d.etag);await dashboard();});
  }
 }else line(panel,'Autorité','Les décisions diplomatiques sont réservées aux mandats compétents.');
 for(const p of d.offers)line(panel,p.from+' → '+p.to,p.action+' · '+p.status+' · '+p.created_on);
}
async function cohorts(){const scope=$('rank-scope').value==='global'?'global':String(universe);const r=await request('/career-worlds/rankings/'+scope+'/cohorts');clear($('rank-cohort'));for(const c of r.cohorts)option($('rank-cohort'),c.cohort_sha,c.admission_mode+' · '+c.cohort_sha.slice(0,8));await ranking();}
async function ranking(){clear($('ranking'));const id=$('rank-cohort').value;if(!id){$('ranking').append(el('p','Aucune cohorte.'));return;}const scope=$('rank-scope').value==='global'?'global':String(universe);const r=await request('/career-worlds/rankings/'+scope+'/'+id);if(!r.rows.length)$('ranking').append(el('p','Aucun score qualifié (365 jours effectifs minimum).'));for(const row of r.rows)line($('ranking'),row.rank+'. '+(row.is_you?'Vous':row.player),row.score+' points · '+row.tenure_days+' jours');}
$('rank-scope').addEventListener('change',()=>run(cohorts));$('rank-cohort').addEventListener('change',()=>run(ranking));$('rank-refresh').addEventListener('click',()=>run(cohorts));
async function globalCompetition(panel,page=1,snapshot=null){
 const r=await request('/global-competition'+(snapshot?'/'+page+'/'+snapshot:''));
 clear(panel);
 line(panel,r.release_profile==='fr-v1'?'Classement global France':'Classement global — tous les modes',fmt.format(r.total)+' joueurs qualifiés');
 line(panel,'Qualification','365 jours de pouvoir effectif ; le crédit de carrière vérifié est ajouté au temps, sans effacer ce minimum.');
 line(panel,'Comparabilité','Classement expérimental : modèles économiques non calibrés entre pays et modes.');
 for(const p of r.rows)line(panel,p.rank+' · '+(p.is_you?'Vous':p.player)+' · '+countryLabel(p.country)+' · '+(p.mode==='career'?'Carrière':'Direction nationale'),fmt.format(p.score)+' points · '+p.control_days+' jours + '+p.credit_days+' jours crédités');
 if(!r.rows.length)line(panel,'Résultat','Aucun joueur n’a encore atteint le seuil requis.');
 if(page>1)button(panel,'Page précédente',()=>globalCompetition(panel,page-1,r.snapshot));
 if(page*50<r.total)button(panel,'Page suivante',()=>globalCompetition(panel,page+1,r.snapshot));
}
$('global-rank-refresh').addEventListener('click',()=>run(()=>globalCompetition($('global-competition'))));

const countryNames=new Intl.DisplayNames(['fr'],{type:'region'});
const countryLabel=code=>countryNames.of(code)||code;
const fmt=new Intl.NumberFormat('fr-FR');
function observedLabel(v){return !v||v.value===null?'Non disponible':fmt.format(v.value)+' '+v.unit+' ('+v.year+', '+(v.kind||v.classification)+')';}
$('international-btn').addEventListener('click',()=>run(internationalLobby));
$('international-prev').addEventListener('click',()=>run(async()=>{internationalPage=Math.max(1,internationalPage-1);await internationalLobby();}));
$('international-next').addEventListener('click',()=>run(async()=>{internationalPage++;await internationalLobby();}));
let internationalDirectory=null;
function internationalChoices(){
 const no=$('international-choice').value;const row=internationalDirectory.universes.find(u=>String(u.universe_no)===no);
 clear($('international-country'));
 const slots=row?row.slots.filter(s=>s.controller==='ai'):internationalDirectory.playable_country_pilot.map(country=>({country}));
 for(const s of slots)option($('international-country'),s.country,countryLabel(s.country));
}
$('international-choice').addEventListener('change',internationalChoices);
async function internationalLobby(){
 internationalMode=true;internationalNo=null;world=null;universe=null;$('lobby').hidden=true;$('dashboard').hidden=true;$('international-dashboard').hidden=true;$('international-lobby').hidden=false;
 const data=await request('/universes/page/'+internationalPage);internationalDirectory=data;
 clear($('international-worlds'));clear($('international-choice'));option($('international-choice'),'','Sélection automatique');
 for(const u of data.universes){
  const item=el('div');item.className='entry';item.append(el('span','Univers '+u.universe_no+' · '+u.committed_day+' · '+u.vacant+'/'+u.slots.length+' États disponibles'));
  const own=u.slots.find(s=>s.is_you);
  if(own)button(item,'Reprendre '+countryLabel(own.country),async()=>{internationalNo=u.universe_no;await internationalDashboard();});
  else if(u.joinable)option($('international-choice'),String(u.universe_no),'Univers '+u.universe_no);
  $('international-worlds').append(item);
 }
 internationalChoices();say('Univers internationaux · page '+internationalPage);
}
$('international-join').addEventListener('submit',e=>{e.preventDefault();run(async()=>{
 const country=$('international-country').value,no=$('international-choice').value;
 if(!country)throw Error('Aucun État disponible.');
 const joined=await request('/universes/join','POST',{country,...(no?{universe_no:Number(no)}:{})});
 internationalNo=joined.universe_no;await internationalDashboard();
});});
async function internationalDashboard(){
 if(!internationalNo)throw Error('Univers non sélectionné.');
 const d=await request('/universes/'+internationalNo+'/international');
 const root='/worlds/'+encodeURIComponent(d.world_id);
 $('international-lobby').hidden=true;$('international-dashboard').hidden=false;
 $('international-title').textContent='Univers '+d.universe_no+' · '+countryLabel(d.country)+' · '+d.day;
 for(const id of ['international-own','international-actions','international-diplomacy','international-incoming','international-history','international-observations','international-trade','international-roster','international-ranking'])clear($(id));
 line($('international-own'),'État contrôlé',countryLabel(d.country));line($('international-own'),'Génération de contrôle',d.generation);
 const mode=select($('international-actions'),'Orientation diplomatique automatique',[['cooperative','Coopérative'],['balanced','Équilibrée'],['cautious','Prudente']]);mode.value=d.diplomacy_programme;
 if(!d.game_over)button($('international-actions'),'Enregistrer',async()=>{await request('/universes/'+d.universe_no+'/programme','POST',{diplomacy:mode.value});await internationalDashboard();});
 button($('international-actions'),'Quitter le contrôle de cet État',async()=>{if(confirm('Rendre cet État à la simulation automatique ?')){await request('/universes/'+d.universe_no+'/membership','DELETE');await internationalLobby();}});
 const actorLabels=new Map([[d.actor_id,countryLabel(d.country)],...d.actors.map(a=>[a.id,a.label])]);
 const actions={dialogue:'Dialogue',humanitarian_assistance:'Assistance humanitaire',trade_cooperation:'Coopération commerciale',treaty_proposal:'Proposition de traité',express_support:'Déclaration de soutien',express_opposition:'Déclaration d’opposition',sanctions_proposal:'Proposition de sanctions (sans effet automatique)'};
 if(!d.game_over){
  const target=select($('international-diplomacy'),'Interlocuteur',d.actors.map(a=>[a.id,a.label]));
  const action=select($('international-diplomacy'),'Action',Object.entries(actions));
  button($('international-diplomacy'),'Envoyer',async()=>{await request(root+'/diplomacy/proposals','POST',{from:d.actor_id,to:target.value,action:action.value},d.diplomacy_etag);await internationalDashboard();});
 }
 for(const p of d.incoming){
  const item=el('div');line(item,actorLabels.get(p.from)||p.from,actions[p.action]||p.action);line(item,'Échéance',p.response_deadline);
  if(!d.game_over)for(const [accept,label] of [[true,'Accepter en principe'],[false,'Refuser']])button(item,label,async()=>{await request(root+'/diplomacy/responses','POST',{responder:d.actor_id,proposal_id:p.id,accepted:accept},d.diplomacy_etag);await internationalDashboard();});
  $('international-incoming').append(item);
 }
 if(!d.incoming.length)line($('international-incoming'),'Propositions reçues','Aucune en attente');
 for(const p of d.recent_offers)line($('international-history'),(actorLabels.get(p.from)||p.from)+' → '+(actorLabels.get(p.to)||p.to),(actions[p.action]||p.action)+' · '+p.status);
 const own=d.countries.find(c=>c.is_you);
 const calendar=d.national_electoral_calendar;
 if(calendar){
  line($('international-observations'),'Échéances électorales','Calendrier documentaire et projections ordinaires ; aucun résultat déduit de la seule date.');
  const kinds={lower_or_single_chamber_renewal:'Renouvellement de la chambre',presidential_election:'Élection présidentielle',confederation_presidency_selection:'Présidence de la Confédération',federal_council_renewal:'Conseil fédéral'};
  for(const event of calendar.events)line($('international-observations'),kinds[event.kind]||event.kind,(event.day||event.month)+' · '+event.designation);
 }
 if(own){
  for(const [k,label] of [['gdp','PIB de référence'],['population','Population de référence'],['budget','Budget de référence'],['gdp_per_capita','PIB par habitant historique']])line($('international-observations'),label,observedLabel(own.observations[k]));
  line($('international-observations'),'Institutions nationales',own.national_institution_clock?'Horloge institutionnelle active':'Module national non disponible');
  line($('international-observations'),'Économie domestique',own.domestic_policy?'Moteur français':(d.national_fiscal_ledger?'Budget normalisé expérimental':'Projection partielle, sans budget dynamique'));
  const profile=own.national_reference,sc=own.consumption_scenario;
  if(profile){
   line($('international-observations'),'Renouvellement ordinaire (mois de scénario)',profile.next_ordinary_chamber_renewal_month);
   line($('international-observations'),'Mode de gouvernement de référence',profile.government_mode);
   const keys={household_npish_consumption_per_capita_real:'Consommation réelle par habitant',gdp_per_capita_ppp_real:'PIB réel par habitant en PPA',central_government_debt:'Dette de l’administration centrale (% PIB)',revenue_excluding_grants_central_government:'Recettes centrales hors dons',expense_central_government:'Dépenses centrales',tax_revenue_central_government:'Recettes fiscales centrales',youth_unemployment_modelled:'Chômage des jeunes',gini_index:'Indice de Gini',total_natural_resource_rents:'Rentes des ressources naturelles',government_education_expenditure_share:'Dépenses publiques d’éducation',physicians_density:'Médecins pour 1 000 habitants',hospital_beds_density:'Lits hospitaliers pour 1 000 habitants'};
   for(const [id,label] of Object.entries(keys))line($('international-observations'),label,observedLabel(profile.observations[id]));
  }
  if(own.federal_budget_procedure){
   const g=own.federal_budget_procedure;
   line($('international-observations'),'Budget fédéral allemand','Procédure de loi de finances rectificative distincte du modèle macroéconomique ; preuves institutionnelles requises.');
   line($('international-observations'),'Délais du pilote','21 jours de consultation du Bundesrat puis fenêtre de médiation de 21 jours.');
   line($('international-observations'),'Textes enregistrés',String(g.bills.length)+' (Assemblée fictive de '+g.bundestag_seats+' sièges)');
   for(const b of g.bills)line($('international-observations'),'Texte '+b.id,b.status+' — '+b.fiscal_year+' ; sans écriture comptable automatique');
   line($('international-observations'),'Autorité',g.completion_model?'Dépôt fédéral, votes et médiation simulés ; contrôle prudent des emprunts, périmètre primaire externe uniquement.':'Dépôt fédéral uniquement ; médiation et contrôle intégral non implémentés.');
   if(g.authorized_envelope){
    const fmtCents=v=>fmt.format(v/100)+' €';
    line($('international-observations'),'Enveloppe fédérale 2027 autorisée (scénario)',fmtCents(g.authorized_envelope.expense_cents));
    line($('international-observations'),'Emprunt net autorisé (scénario)',fmtCents(g.authorized_envelope.net_credit_cents));
    line($('international-observations'),'Hypothèse de consolidation','Variations de recettes externes et de dépenses primaires externes, hors transferts internes, intérêts et opérations financières ; aucun nouvel emprunt autorisé par ce pilote.');
   }
   if(g.ballot_model)line($('international-observations'),'Vote','Simulation indépendante sur sièges historiques normalisés ou résultats électoraux du jeu ; aucune prédiction réelle.');
   if(g.public_player_authority&&(!g.completion_model||d.day.startsWith('2027-'))){
    const form=el('section');form.append(el('h4','Déposer une loi de finances rectificative'));
    const amount=label=>{const l=el('label',label);const x=el('input');x.type='number';x.step='1';x.min='-100000000000';x.max='100000000000';x.value='0';l.append(x);form.append(l);return x;};
    const receipts=amount('Variation des recettes (€ entiers)');const expenses=amount('Variation des dépenses (€ entiers)');
    button(form,'Déposer le projet',async()=>{
     const r=Number(receipts.value),e=Number(expenses.value);
     if(!receipts.value||!expenses.value||!Number.isSafeInteger(r)||!Number.isSafeInteger(e)||Math.max(Math.abs(r),Math.abs(e),Math.abs(e-r))>100000000000)throw Error('Montants invalides.');
     await request('/universes/'+internationalNo+'/german-budget-draft','POST',{fiscal_year:Number(d.day.slice(0,4)),receipts_delta_cents:r*100,expense_delta_cents:e*100,financing_delta_cents:(e-r)*100},g.institution_etag);
     await internationalDashboard();say('Projet déposé ; aucun budget promulgué.');
    });
    $('international-observations').append(form);
   }
  }
  const ledger=d.national_fiscal_ledger;
  if(ledger){
   const pct=v=>(100*v/ledger.reference_gdp_units).toFixed(4)+' % du PIB de référence';
   line($('international-observations'),'Trésorerie simulée',pct(ledger.state.stocks.cash));
   line($('international-observations'),'Dette brute simulée',pct(ledger.state.stocks.gross_debt));
   line($('international-observations'),'Facilité de financement restante',pct(ledger.state.credit_remaining));
   line($('international-observations'),'Arriérés simulés',pct(Object.values(ledger.state.arrears).reduce((a,b)=>a+b,0)));
   const ratios=ledger.current_fiscal_ratios;
   if(ratios){const currentPct=v=>(v/100).toFixed(2)+' % du PIB nominal simulé';
    line($('international-observations'),'Ratio de dette brute courant',currentPct(ratios.gross_debt_bps));
    line($('international-observations'),'Ratio de trésorerie courant',currentPct(ratios.cash_bps));
    line($('international-observations'),'Arriérés primaires',currentPct(ratios.primary_arrears_bps));
    line($('international-observations'),'Arriérés d’intérêts',currentPct(ratios.interest_arrears_bps));
    line($('international-observations'),'Principal en retard (déjà inclus dans la dette)',currentPct(ratios.principal_arrears_included_in_debt_bps));
    line($('international-observations'),'Dénominateur courant','PIB réel × indice des prix à la consommation ; proxy nominal expérimental, hors classement.');
   }
   const scenario=ledger.budget_scenario, programme=ledger.budget_programme;
   if(programme){
    const names={manual:'Aucune orientation automatique',consolidation:'Consolidation budgétaire',public_services:'Services publics',lower_receipts:'Réduction des recettes et des dépenses',investment:'Investissement'};
    line($('international-observations'),'Programme économique automatique',names[programme.programme]||programme.programme);
    line($('international-observations'),'Continuité','Orientation fictive à partir du jour suivant ; une décision explicite prévaut. Conservée après un départ volontaire.');
    if(programme.enabled&&!d.game_over){
     const panel=el('section');const choice=select(panel,'Orientation économique',Object.keys(programme.choices).map(k=>[k,names[k]||k]));choice.value=programme.programme;
     button(panel,'Enregistrer le programme économique',async()=>{
      await request('/universes/'+internationalNo+'/budget-programme','POST',{opening_sha:ledger.state_sha256,programme:choice.value});
      await internationalDashboard();say('Orientation économique enregistrée ; aucune loi adoptée.');
     });
     $('international-observations').append(panel);
    }
   }
   if(scenario?.active||scenario?.pending){
    const p=scenario.active||scenario.pending;
    line($('international-observations'),'Scénario budgétaire expérimental',p.effective_day+' → '+p.expires_day_exclusive+' (fin exclue) ; recettes '+p.receipts_change_bps/100+' %, dépenses '+p.primary_spending_change_bps/100+' % ; aucune loi adoptée');
   }
   if(ledger.federal_bridge?.bill_ids?.length)line($('international-observations'),'Ajustement fédéral quotidien',fmt.format(ledger.federal_bridge.other_received)+' recettes / '+fmt.format(ledger.federal_bridge.primary_due)+' dépenses (unités normalisées)');
   if(['wp130-normalized-fiscal-world-v3','wp130-normalized-fiscal-world-v4'].includes(ledger.version)&&!scenario?.active&&!ledger.federal_bridge?.bill_ids?.length){
    const panel=el('section');panel.append(el('h3','Étude budgétaire sur un an'));
    panel.append(el('p','Variation relative des enveloppes annuelles ; aucune mesure adoptée. Coefficients non calibrés.'));
    const choices=[[-1000,'−10 %'],[-500,'−5 %'],[0,'Sans changement'],[500,'+5 %'],[1000,'+10 %']];
    const receipts=select(panel,'Recettes publiques',choices);receipts.value='0';
    const spending=select(panel,'Dépenses primaires',choices);spending.value='0';
    const result=el('div');result.setAttribute('aria-live','polite');
    if(!scenario?.pending&&(!programme||programme.programme==='manual'))button(panel,'Comparer au budget inchangé',async()=>{
     const p=await request('/universes/'+internationalNo+'/budget-preview','POST',{receipts_change_bps:Number(receipts.value),primary_spending_change_bps:Number(spending.value)});
     clear(result);line(result,'Période',p.opening_day+' → '+p.end_day);
     for(const [k,label] of [['gross_debt','Dette brute'],['cash','Trésorerie'],['primary_arrears','Arriérés primaires']])line(result,label,pct(p.baseline.end[k])+' → '+pct(p.alternative.end[k]));
     for(const [k,label] of [['real_output_index','PIB réel'],['price_index','Prix'],['purchasing_power_index','Pouvoir d’achat']]){
      const ix=v=>v===null?'Non estimé':(v/10000000).toFixed(3);
      line(result,label+' (base 100)',ix(p.baseline.end[k])+' → '+ix(p.alternative.end[k]));
     }
     line(result,'Effet','Aucune modification du budget ou du classement. Recettes non ventilées ; pas d’effet fiscal direct estimé sur les ménages.');
    });
    if(scenario?.enabled&&!scenario?.pending){
     button(panel,'Appliquer comme scénario expérimental (365 jours)',async()=>{
      const p=await request('/universes/'+internationalNo+'/budget-scenario','POST',{opening_sha:ledger.state_sha256,receipts_change_bps:Number(receipts.value),primary_spending_change_bps:Number(spending.value)});
      await internationalDashboard();say('Scénario programmé au '+p.effective_day+' ; aucune loi adoptée.');
     });
    }
    panel.append(result);$('international-observations').append(panel);
   }
   const opening=ledger.opening_forecast;
   if(opening){
    line($('international-observations'),'Dette projetée au 14 mai 2027',pct(opening.opening_gross_debt));
    line($('international-observations'),'Prévisions macroéconomiques',opening.macro_source.source_name+' — '+opening.macro_source.published_on);
    line($('international-observations'),'Prévisions budgétaires',opening.fiscal_source.source_name+' — '+opening.fiscal_source.published_on);
   }
   if(ledger.macro){const m=ledger.macro,ix=v=>(v/10000000).toFixed(3);
    line($('international-observations'),'PIB réel simulé (base 100)',ix(m.real_output_index));
    line($('international-observations'),'Prix simulés (base 100)',ix(m.price_index));
    line($('international-observations'),'Salaire réel indicatif (base 100, non RDB)',ix(m.indicative_real_wage_index));
    line($('international-observations'),'Chômage simulé',m.unemployment_scaled===null?'Non estimé':(m.unemployment_scaled/1000000).toFixed(2)+' %');
   }
   if(ledger.household){const h=ledger.household;
    line($('international-observations'),'Pouvoir d’achat expérimental (base 100)',h.available?(h.purchasing_power_index/10000000).toFixed(3):'Non estimé');
    line($('international-observations'),'Revenus des ménages','Compte normalisé synthétique, parts de revenu et fiscalité supposées ; hors classement.');
   }
   if(ledger.macro?.trade){const t=ledger.macro.trade;
    line($('international-observations'),'Exposition commerciale simulée',t.known_exposure_bps===null?'Inconnue':(t.known_exposure_bps/100).toFixed(2)+' % du PIB historique'+(t.coverage_complete?'':' (couverture partielle)'));
   }
   line($('international-observations'),'Périmètre','Administrations publiques ; scénario normalisé, non monétaire, sans échéancier de principal connu. Coefficients non calibrés.');
  }
  const fiscal=own.fiscal_scenario;
  if(fiscal){
   const share=(v,year)=>v===null?'Données insuffisantes':(v/100).toFixed(2)+' % du PIB de référence ('+year+')';
   line($('international-observations'),'Écart recettes hors dons − charges centrales (hors solde complet)',share(fiscal.revenue_minus_expense_excluding_grants_bps_gdp,fiscal.gap_reference_year));
   line($('international-observations'),'Manque à gagner fiscal hypothétique',share(fiscal.trade_tax_shortfall_bps_reference_gdp,fiscal.tax_reference_year));
   if(fiscal.trade_tax_shortfall_usd_reference_year!==null)line($('international-observations'),'Équivalent fiscal hypothétique',fmt.format(fiscal.trade_tax_shortfall_usd_reference_year)+' USD de référence ('+fiscal.tax_reference_year+')');
   line($('international-observations'),'Hypothèse fiscale','Sensibilité unitaire fictive à la pression commerciale ; aucun budget ni score modifié.');
  }
  if(sc){
   line($('international-observations'),'Indice de consommation simulé (base 100)',sc.scenario_index_bps===null?'Non calculable':(sc.scenario_index_bps/100).toFixed(2));
   line($('international-observations'),'Tendance historique bornée',sc.historical_annual_trend_bps===null?'Non calculable':(sc.historical_annual_trend_bps/100).toFixed(2)+' %/an');
   line($('international-observations'),'Pression commerciale simulée',sc.trade_stress_bps===null?'Données insuffisantes':(sc.trade_stress_bps/100).toFixed(2)+' points d’indice');
   line($('international-observations'),'Périmètre','Projection expérimentale, ni revenu réel ni score.');
  }
 }
 for(const p of d.trade_effects)line($('international-trade'),(actorLabels.get(p.from)||p.from)+' → '+(actorLabels.get(p.to)||p.to),p.central_usd===null?'Projection non chiffrable (référence absente)':fmt.format(p.central_usd)+' USD · réduction annuelle hypothétique');
 if(!d.trade_effect_count)line($('international-trade'),'Effets commerciaux','Aucune projection effective concernant cet État');
 for(const c of d.countries)line($('international-roster'),countryLabel(c.country),(c.is_you?'Vous':c.controller)+' · '+(c.national_institution_clock?'Institutions suivies':'Diplomatie seulement'));
 try{
  const panel=$('international-ranking');
  const ranking=await request('/universes/'+d.universe_no+'/rankings');
  line(panel,'Classement général','Durée de contrôle uniquement ; scores économiques séparés.');
  for(const p of ranking.rows)line(panel,p.rank+' · '+(p.is_you?'Vous':p.player)+' · '+countryLabel(p.country),p.control_days+' jours');
  const global=await request('/universe-rankings/global');
  const cohorts=[...(global.pilot_score_cohorts||[]).map(c=>({...c,kind:'score'})),...(global.foreign_score_cohorts||[]).map(c=>({...c,kind:'foreign-score'}))];
  if(cohorts.length){
   const chooser=select(panel,'Cohorte économique expérimentale',cohorts.map(c=>[c.kind+'/'+c.cohort_sha,countryLabel(c.country)+' · '+c.cohort_sha.slice(0,8)]));
   const own=cohorts.find(c=>c.country===d.country);if(own)chooser.value=own.kind+'/'+own.cohort_sha;
   const results=el('div');results.setAttribute('aria-live','polite');
   const display=async(globalScope)=>{
    const route=globalScope?'/universe-rankings/global/':'/universes/'+d.universe_no+'/rankings/';
    const r=await request(route+chooser.value);clear(results);
    line(results,'Périmètre',globalScope?'Tous les univers compatibles':'Cet univers');
    for(const p of r.rows)line(results,p.rank+' · '+(p.is_you?'Vous':p.player),fmt.format(p.score)+' points · '+p.control_days+' jours · '+(p.gain_bps/100).toFixed(2)+' %');
    if(!r.rows.length)line(results,'Résultat','Aucun score compatible.');
   };
   button(panel,'Score de cet univers',()=>display(false));button(panel,'Score global de la cohorte',()=>display(true));panel.append(results);
  }
  const globalDuration=el('div');
  button(panel,'Classement global par durée',async()=>{clear(globalDuration);for(const p of global.rows)line(globalDuration,p.rank+' · '+(p.is_you?'Vous':p.player)+' · '+countryLabel(p.country),p.control_days+' jours');});
  panel.append(globalDuration);
  const mix=el('div');mix.setAttribute('aria-live','polite');
  const combined=async globalScope=>{
   const r=await request(globalScope?'/universe-rankings/global/combined':'/universes/'+d.universe_no+'/rankings/combined');clear(mix);
   line(mix,'Classement économique transversal',globalScope?'Global, postes exécutifs':'Cet univers, postes exécutifs');
   line(mix,'Avertissement','Points bruts expérimentaux ; difficulté économique non calibrée entre pays, carrières françaises séparées.');
   for(const p of r.rows)line(mix,p.rank+' · '+(p.is_you?'Vous':p.player)+' · '+countryLabel(p.country),fmt.format(p.score)+' points · '+p.control_days+' jours');
   if(!r.rows.length)line(mix,'Résultat','Aucun score économique disponible.');
  };
  button(panel,'Score transversal de cet univers',()=>combined(false));
  button(panel,'Score transversal global',()=>combined(true));panel.append(mix);
  const unified=el('div');unified.setAttribute('aria-live','polite');
  button(panel,'Classement global tous modes',()=>globalCompetition(unified));panel.append(unified);
 }catch(e){line($('international-ranking'),'Classement',e.message);}
 say('Publication internationale au '+d.day+'.');
}
