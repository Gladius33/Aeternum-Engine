"""A green generic suite cannot certify missing programme-specific connections."""
import json, os, pathlib
root=pathlib.Path("audit-results");root.mkdir(exist_ok=True)
data=pathlib.Path("games/world-politics/data")
inventory=json.loads((data/"wp-fr-public-source-editions-v2.json").read_text())
def extract(obj):
    if isinstance(obj,dict):
        if obj.get("person")=="yvan-benedetti": yield obj
        for v in obj.values(): yield from extract(v)
    elif isinstance(obj,list):
        for v in obj: yield from extract(v)
rows=list(extract(inventory))
source=json.loads(pathlib.Path("tests/one-shot/source-coverage.json").read_text())
assert len(source["documents"])==2 and all([p["point"] for p in d["points"]]==list(range(1,26)) for d in source["documents"])
points=[p for d in source["documents"] for p in d["points"]]
report={"source_coverage":source,"points_reviewed":len(points),"fully_verified_points":sum(p["coverage"]=="fully_verified" for p in points),"classification":"fictional_game_validation_not_real_world_prediction",
 "source_document_available":True,
 "source_rows": [{"period":r.get("period"),"domain":r.get("domain"),"source":r.get("source"),"measure_ids":r.get("measure_ids",[])} for r in rows],
 "mapped_proxy":"frv1-benedetti-branch-wage",
 "programme_complete":False,
 "domain_coverage":{"legal_adoption":"counterfactual_test","economic":"counterfactual_test","social":"counterfactual_test","societal":"counterfactual_observation",
 "international":"generic_only_not_linked_to_proxy","security":"generic_continuity_only_no_police_policy_model",
 "military":"generic_defense_and_service_only_no_programme_link","other_programme_measures":"point_level_coverage_in_source_manifest"},
 "jobs":{k:os.environ.get(k) for k in ["COUNTERFACTUAL_RESULT","DOMAIN_RESULT","HTTP_RESULT","BROWSER_RESULT"]},
 "release_qualified":False,
 "blockers":["Two public movement documents reviewed; no certified complete 2027 candidate edition","No certified measure-by-measure source mapping","No programme-specific foreign, police or military causal evidence"]}
(root/"coverage.json").write_text(json.dumps(report,indent=2,ensure_ascii=False))
summary=os.environ.get("GITHUB_STEP_SUMMARY")
if summary:
    with open(summary,"a") as f:
        f.write("## Programme qualification: NOT CERTIFIED\n\n")
        for k,v in report["domain_coverage"].items(): f.write(f"- {k}: {v}\n")
        for v in report["blockers"]: f.write(f"- BLOCKER: {v}\n")
print(json.dumps(report,indent=2,ensure_ascii=False))
raise SystemExit(0 if report["fully_verified_points"]==50 and all(v=="success" for v in report["jobs"].values()) else 1)
