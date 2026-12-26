import {demoData, teamDemo} from "../public/crm-workspace/demo.js";

const state = teamDemo(demoData());
process.stdout.write(JSON.stringify(state));
