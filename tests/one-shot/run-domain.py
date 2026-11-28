"""Execute actual repository regressions; never relabel them programme coverage."""
import json, subprocess, sys, pathlib, time
groups = {
 "institutions": ["05-institutions","19-france-49-3","22-france-49-1-49-2","28-french-parliament","39-revision","40-legislation","44-cabinet","134-fr-v1","118-119-career"],
 "economy": ["46-finance","48-fiscal-loop","49-debt","50-financial-crisis","54r-firms","54r-industrial","54r-equity","81-finance-series","85-household-account"],
 "social": ["20-france-social","35-opinion","36-dialogue","51-demography","52-services","53-partners","53b-corporations","53c-causal-audit","54-civil-crisis","54r-party-responses"],
 "international": ["06-diplomacy","09-organizations","12-economic-domain","15-diplomacy-economic-bridge","54r-diplomatic-replies","54r-trade","54r-eu","54r-eu-trade","54r-eu-spillovers","54r-euro-stress","66-commitments","69-commitment-risk","69-financial-disclosure"],
 "defense-continuity": ["37-campaign","38-presidency","70-defense-planning","72-civil-continuity","84-national-service"],
 "long-horizon": ["54r-frf-horizon","54r-frf-financial-integration","54r-frf-native-integration","80-score-horizon","135-fr-qualification"]
}
domain=sys.argv[1]
root=pathlib.Path("audit-results");root.mkdir(exist_ok=True)
rows=[]
for name in groups[domain]:
    t=time.monotonic()
    try:
        p=subprocess.run(["php","-d","memory_limit=1024M","tests/wp"+name+".php"],capture_output=True,text=True,timeout=300)
        code=p.returncode; log=p.stdout+p.stderr
    except subprocess.TimeoutExpired:
        code=124; log="Timeout"
    (root/(name+".log")).write_text(log)
    rows.append({"test":name,"exit":code,"seconds":round(time.monotonic()-t,2),"scope":"generic_regression"})
    print(name,code,flush=True)
(root/(domain+".json")).write_text(json.dumps(rows,indent=2))
sys.exit(any(r["exit"] for r in rows))
