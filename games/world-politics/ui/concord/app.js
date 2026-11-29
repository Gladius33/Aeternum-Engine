(function () {
  var DAYS = 90;
  var REGALIAN = [
    ["army", "Armée"],
    ["magistracy", "Magistrature"],
    ["police", "Police"],
    ["general_finances", "Finances"],
    ["diplomacy", "Diplomatie"],
    ["public_services", "Services publics"],
  ];
  var LABELS = { doctrine: "Doctrine", window: "Fenêtre", concord: "Office", shaken: "Ébranlée" };
  var STEPS = [
    ["doctrine", "Doctrine", "La durée avant la fenêtre ne donne rien."],
    ["window", "Fenêtre", "Faillite et chaos, et le régime ne tient plus."],
    ["concord", "Office", "Quatre-vingt-dix jours de concorde, sans élection."],
    ["regalian", "Régalien", "Six fonctions. Aucune assemblée ne délibère."],
    ["shaken", "Ébranlement", "L’office tombe. Une initiative restreinte peut le rendre."],
  ];
  var state = {
    concordDays: 0, windowOpen: false, office: null, assemblySubmissionRequired: true,
    legitimacy: "doctrine", bankruptcy: false, chaos: false, regimeHolds: true,
    restrictedVote: true, windowStillOpen: true, lastAct: null,
    notice: "La durée de doctrine ne confère aucun office.",
  };

  function paint() {
    document.querySelector("[data-seal]").setAttribute("data-state", state.legitimacy);
    document.querySelector("[data-legitimacy]").textContent = LABELS[state.legitimacy];
    document.querySelector("[data-office]").textContent = state.office === "concord_government" ? "Gouvernement de concorde" : "Aucun office";
    document.querySelector("[data-days]").innerHTML = state.concordDays + "<span> / " + DAYS + " jours</span>";
    document.querySelector("[data-fact=assemblies]").textContent = state.assemblySubmissionRequired ? "requises" : "non requises";
    document.querySelector("[data-notice]").textContent = state.notice;
    var active = state.legitimacy === "concord" && state.lastAct ? "regalian" : state.legitimacy === "concord" ? "concord" : state.legitimacy;
    document.querySelectorAll("#steps li").forEach(function (li) {
      li.setAttribute("data-on", li.getAttribute("data-step") === active ? "true" : "false");
    });
    document.querySelectorAll("[data-world]").forEach(function (b) {
      b.setAttribute("aria-pressed", String(!!state[b.getAttribute("data-world")]));
    });
    document.querySelectorAll("[data-regalian]").forEach(function (b) {
      var on = state.legitimacy === "concord" && state.lastAct === b.textContent;
      b.disabled = state.legitimacy !== "concord";
      b.setAttribute("data-on", on ? "true" : "false");
    });
  }
  function set(next) { state = next; paint(); }
  function hold(days) {
    if (state.office !== null) return set(Object.assign({}, state, { notice: "La doctrine se tient avant l’office." }));
    set(Object.assign({}, state, {
      concordDays: state.concordDays + days,
      legitimacy: state.windowOpen ? "window" : "doctrine",
      notice: state.windowOpen ? "La fenêtre est ouverte. La durée seule n’a pas encore donné l’office." : "Durée tenue. Aucun office.",
    }));
  }
  function open() {
    if (state.office !== null) return set(Object.assign({}, state, { notice: "La fenêtre se constate avant l’office." }));
    if (!state.bankruptcy || !state.chaos || state.regimeHolds) {
      return set(Object.assign({}, state, { notice: "Le régime tient encore. La fenêtre reste fermée." }));
    }
    set(Object.assign({}, state, { windowOpen: true, legitimacy: "window", notice: "Fenêtre ouverte. La crise ne confère pas l’office." }));
  }
  function assume() {
    if (!state.windowOpen) return set(Object.assign({}, state, { notice: "Aucune fenêtre de concorde." }));
    if (state.concordDays < DAYS) return set(Object.assign({}, state, { notice: "La concorde est trop courte pour l’office." }));
    if (state.office !== null) return set(Object.assign({}, state, { notice: "L’office est déjà tenu." }));
    set(Object.assign({}, state, {
      office: "concord_government", assemblySubmissionRequired: false, legitimacy: "concord",
      notice: "Gouvernement de concorde. Sans élection. Sans soumission aux assemblées.",
    }));
  }
  function act(id, label) {
    if (state.office !== "concord_government" || state.legitimacy !== "concord") {
      return set(Object.assign({}, state, { notice: "Pas de gouvernement de concorde." }));
    }
    set(Object.assign({}, state, { lastAct: label, notice: label + ". Acte non soumis à une assemblée." }));
  }
  function shake() {
    if (state.office === null) return set(Object.assign({}, state, { notice: "Aucun office à ébranler." }));
    set(Object.assign({}, state, {
      legitimacy: "shaken", office: null, assemblySubmissionRequired: true, lastAct: null,
      notice: "Concorde ébranlée. L’office tombe. Aucun score de carrière.",
    }));
  }
  function restore() {
    if (state.legitimacy !== "shaken") return set(Object.assign({}, state, { notice: "La concorde n’est pas ébranlée." }));
    if (!state.restrictedVote || !state.windowStillOpen) return set(Object.assign({}, state, { notice: "L’initiative ne rétablit pas la concorde." }));
    if (state.concordDays < DAYS) return set(Object.assign({}, state, { notice: "La concorde est trop courte pour l’office." }));
    set(Object.assign({}, state, {
      windowOpen: true, office: "concord_government", assemblySubmissionRequired: false, legitimacy: "concord",
      notice: "Initiative restreinte : la concorde est rétablie.",
    }));
  }

  var steps = document.getElementById("steps");
  STEPS.forEach(function (step, i) {
    var li = document.createElement("li");
    li.setAttribute("data-step", step[0]);
    li.innerHTML = "<strong>" + (i + 1) + " " + step[1] + "</strong><span>" + step[2] + "</span>";
    steps.appendChild(li);
  });
  function pill(label, key, host) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "pill";
    b.textContent = label;
    b.setAttribute("data-world", key);
    b.addEventListener("click", function () {
      var next = Object.assign({}, state);
      next[key] = !state[key];
      set(next);
    });
    host.appendChild(b);
  }
  pill("Faillite", "bankruptcy", document.getElementById("world-facts"));
  pill("Chaos", "chaos", document.getElementById("world-facts"));
  pill("Le régime tient", "regimeHolds", document.getElementById("world-facts"));
  function command(label, fn, host, wax) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = wax ? "wax" : "pill";
    b.textContent = label;
    b.setAttribute("data-command", label);
    b.addEventListener("click", fn);
    host.appendChild(b);
  }
  var actions = document.getElementById("actions");
  command("Tenir 30 jours", function () { hold(30); }, actions, false);
  command("Tenir 90 jours", function () { hold(90); }, actions, false);
  command("Constater la fenêtre", open, actions, false);
  command("Recevoir l’office", assume, actions, true);
  var reg = document.getElementById("regalian");
  REGALIAN.forEach(function (item) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "reg";
    b.textContent = item[1];
    b.setAttribute("data-regalian", item[0]);
    b.addEventListener("click", function () { act(item[0], item[1]); });
    reg.appendChild(b);
  });
  pill("Initiative restreinte", "restrictedVote", document.getElementById("restore-facts"));
  pill("La fenêtre tient encore", "windowStillOpen", document.getElementById("restore-facts"));
  var restoreHost = document.getElementById("restore-actions");
  command("Ébranler la concorde", shake, restoreHost, false);
  command("Restaurer", restore, restoreHost, false);
  paint();
})();
