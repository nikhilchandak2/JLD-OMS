import {apply, view, emptyState, scheduledWork, canSee, record, markFileOpened} from "../public/crm-workspace/core.js";

const chunks = [];
for await (const chunk of process.stdin) chunks.push(chunk);
const input = JSON.parse(Buffer.concat(chunks).toString("utf8") || "{}");

try {
  if (input.op === "empty") {
    process.stdout.write(JSON.stringify({state: emptyState()}));
  } else if (input.op === "view") {
    process.stdout.write(JSON.stringify({state: view(input.state, input.user)}));
  } else if (input.op === "apply") {
    process.stdout.write(JSON.stringify(apply(input.state, input.user, input.cmd, input.now)));
  } else if (input.op === "scheduled") {
    const state = input.state;
    const metrics = scheduledWork(state, input.now);
    process.stdout.write(JSON.stringify({state, metrics}));
  } else if (input.op === "canSee") {
    process.stdout.write(JSON.stringify({ok: canSee(input.state, input.user, record(input.state, input.id) || input.record)}));
  } else if (input.op === "markFileOpened") {
    const state = input.state;
    markFileOpened(state, input.user, input.file, input.now);
    process.stdout.write(JSON.stringify({state}));
  } else {
    throw new Error("Unknown CRM engine operation.");
  }
} catch (error) {
  process.stdout.write(JSON.stringify({error: error.message || "CRM engine failed."}));
  process.exitCode = 1;
}
