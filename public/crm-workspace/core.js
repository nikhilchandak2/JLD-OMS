export const stages=["New lead","Contact initiated","Requirement understood","Sample planned","Sample dispatched","Sample received by customer","Laboratory evaluation pending","Laboratory approved","Commercial trial planned","Commercial trial in progress","Quotation or negotiation","First order received","Regular supply","On hold","Lost"];
export const relationships=["Not yet assessed","Excellent","Good","Okay","Bad"];
export const conversions=["Not yet assessed","Very easy","Easy","Moderate","Difficult","Very difficult"];
export const customerStates=["Prospect","Active opportunity","Trial customer","Regular customer","Dormant customer","Lost customer"];
export const dealStages=["Contacted","Sampling in process","Trials ongoing","Active"];
export const coldDealStage="Cold";
export const supportTypes=["Technical support","Manager support","Director-level intervention support"];
export const defaultAreas=["Gujarat","North India","Bangladesh","Saudi Arabia"];
export const salesAreas=s=>s.settings.areas||defaultAreas;
function accountArea(s,c){return c?.area??s.users.find(p=>p.id===c?.owner)?.area??""}
function inArea(s,u,c){return director(u)||accountArea(s,c)===(u.area||"")}
export const roles=["Administrator","Management","Sales manager","Sales","Technical"];
export const kinds=["customer","contact","opportunity","activity","sample","trial","task","support","document","comment","quotation","draft","segment","report","optionRequest","order"];
export const uuid=()=>crypto.randomUUID();
export const managed=u=>["Management","Sales manager","Administrator"].includes(u.role);
export function day(d=new Date(),tz="Asia/Kolkata"){const a=new Intl.DateTimeFormat("en-CA",{timeZone:tz,year:"numeric",month:"2-digit",day:"2-digit"}).formatToParts(d);return ["year","month","day"].map(k=>a.find(v=>v.type===k).value).join("-")}
export function addDays(date,n){let d=new Date(date+"T12:00:00Z");d.setUTCDate(d.getUTCDate()+Number(n));return d.toISOString().slice(0,10)}
export function emptyState(){return {records:[],users:[],audit:[],files:[],receipts:[],settings:{types:[],products:[],stages,timezone:"Asia/Kolkata",interval:3,trigger:"Dispatch",escalate:3,reactivate:15,recipients:"",emailTime:"18:00",broadRoles:[],exports:["Administrator","Management","Sales","Technical"]}}}
export const weight=(q,u)=>q===""||q==null||!Number.isFinite(Number(q))?null:u==="kg"?Number(q)/1000:u==="t"?Number(q):null;
export const record=(s,id)=>s.records.find(r=>r.id===id);
export const director=u=>["Administrator","Management"].includes(u.role);
export const defaultFolders=["Technical data sheets","Pricing","Training","General"];
export const folderOf=r=>r.folder||(r.category==="Price list"?"Pricing":r.category==="Technical data sheet"?"Technical data sheets":"General");
export function discussionRows(activity,side){
 const material=activity[side+"Material"]??"",price=activity[side+"Price"]??"";
 const first=material!==""||price!==""?[{material,price}]:[];
 return first.concat(activity[side+"AdditionalGrades"]||[]);
}
export function customerCurrency(country){
 const value=String(country||"").normalize("NFKC").trim().toLowerCase();
 if(!value)return "";
 return ["india","indian","ind","in","bharat","भारत","republic of india"].includes(value)?"INR":"USD";
}
export function canAssign(s,u,id){
 const target=s.users.find(p=>p.active&&p.id===id);
 return !!target&&(target.id===u.id||director(u)||(u.role==="Sales manager"&&target.manager===u.id&&(target.area||"")===(u.area||"")&&["Sales","Technical"].includes(target.role)));
}
export function canSee(s,u,r){
 if(!r||!u?.active)return false;
 if(r.kind==="document"){
  if(director(u)||r.owner===u.id)return true;
  if(r.archived||r.status!=="Approved/current")return false;
  return r.accessMode==="Selected employees"?(r.readers||[]).includes(u.id):(r.audience||roles).includes(u.role);
 }
 if(director(u))return true;
 const team=id=>u.role==="Sales manager"&&s.users.some(p=>p.id===id&&sameAreaReport(u,p));
 if(r.restricted&&!managed(u))return false;
 if(["report","segment","optionRequest"].includes(r.kind))return r.owner===u.id||team(r.owner);
 const c=r.kind==="customer"?r:record(s,r.customer);
 if(!c||!inArea(s,u,c))return false;
 if(r.kind==="task"||r.kind==="activity")return r.owner===u.id||r.by===u.id||team(r.owner);

 if(u.role==="Sales manager"&&(team(c.owner)||team(r.owner)))return true;
 if(c.owner===u.id||(c.collaborators||[]).includes(u.id)){
  if(["customer","contact","comment"].includes(r.kind))return true;
  if(r.owner===u.id||r.by===u.id||r.kind==="support"&&r.team===u.role)return true;
 }
 if(u.role==="Technical"){
  const requests=s.records.filter(x=>x.kind==="support"&&x.customer===c.id&&!x.archived&&(x.owner===u.id||x.team==="Technical"));
  return requests.length>0&&(["customer","contact"].includes(r.kind)||requests.some(x=>x.id===r.id||x.linked===r.id||(r.kind==="comment"&&r.linked===x.id)));
 }
 return false;
}
export function dueFollowup(r,today){
 return ["support","quotation"].includes(r.kind)&&r.due&&r.due<=today&&r.followedUpDue!==r.due&&!["Closed","Resolved","Accepted","Declined"].includes(r.status);
}
export function leaderboard(s,u){
 const end=day(new Date(),s.settings.timezone),start=addDays(end,-29);
 return s.users.filter(p=>p.active&&["Sales","Sales manager"].includes(p.role)&&(director(u)||p.id===u.id||u.area&&p.area===u.area)).map(p=>{
  const rows=s.records.filter(r=>!r.archived&&r.owner===p.id&&accountArea(s,record(s,r.customer))===(p.area||""));
  const within=value=>value&&value.slice(0,10)>=start&&value.slice(0,10)<=end;
  return {name:p.name,area:p.area||"",completed:rows.filter(r=>r.kind==="task"&&r.status==="Completed"&&within(r.completedAt)).length,
   contacted:new Set(rows.filter(r=>r.kind==="activity"&&within(r.interaction)).map(r=>r.customer)).size,
   converted:rows.filter(r=>r.kind==="opportunity"&&["First order received","Regular supply"].includes(r.stage)&&within(r.stageSince)).length};
 }).sort((a,b)=>b.completed-a.completed||b.contacted-a.contacted||a.name.localeCompare(b.name));
}
export function tracksEmployees(u){
 return !!u?.active&&["Administrator","Sales manager"].includes(u.role);
}
function sameAreaReport(manager,employee){
 return employee.manager===manager.id&&(employee.area||"")===(manager.area||"");
}
export function view(s,u){
 const records=s.records.filter(r=>canSee(s,u,r)),ids=new Set(records.map(r=>r.id));
 const customers=new Set(records.filter(r=>r.customer).map(r=>r.customer));
 for(const id of customers){const c=record(s,id);if(c&&!ids.has(id))records.push({id,title:c.title,kind:"customer",summaryOnly:true})}
 const users=s.users.filter(p=>director(u)||p.id===u.id||p.id===u.manager||(p.area||"")===(u.area||"")).map(p=>({id:p.id,name:p.name,role:p.role,active:p.active,area:p.area||"",manager:p.manager||"",...(u.role==="Administrator"?{email:p.email,phone:p.phone||""}:{})}));
 const receipts=(s.receipts||[]).filter(v=>ids.has(v.record)&&(v.user===u.id||director(u)||u.role==="Sales manager"&&s.users.some(p=>p.id===v.user&&p.manager===u.id&&(p.area||"")===(u.area||""))));
 const trackingIds=tracksEmployees(u)?users.filter(p=>u.role==="Administrator"||sameAreaReport(u,p)).map(p=>p.id):[];
 return {users,records,trackingIds,leaderboard:leaderboard(s,u),receipts,audit:s.audit.filter(a=>ids.has(a.record)),files:s.files.filter(f=>ids.has(f.record)),settings:{...s.settings,areas:director(u)?salesAreas(s):[u.area].filter(Boolean),recipients:u.role==="Administrator"?s.settings.recipients:""}};
}
export function markFileOpened(s,u,file,now=new Date().toISOString()){
 const doc=record(s,file.record);if(doc?.kind!=="document"||!canSee(s,u,doc))return;
 s.receipts??=[];const id=file.id+":"+u.id+":"+(doc.docVersion||"1");
 if(!s.receipts.some(r=>r.id===id))s.receipts.push({id,record:doc.id,file:file.id,version:doc.docVersion||"1",user:u.id,openedAt:now});
}
export function optionKey(name) {
 return name.normalize("NFKC").trim().replace(/\s+/gu," ").toLowerCase();
}

// Stage options with the record so cancelled or invalid entries never alter shared master data.
function saveEntryChoices(settings,record,previous,additions) {
 const fields=record.kind==="customer"?[["productionTypes","types"],["gradeRequirement","products"]]:[["grades","products"]];
 for (const [field,list] of fields) {
  if (record[field]==null) continue;
  requireThat(Array.isArray(record[field]),"Select one or more options from the list.");
  const canonical = new Map(settings[list].map(value=>[optionKey(value),value]));
  const requested = new Set((additions?.[list]||[]).map(optionKey));
  const selected = new Set();
  for (const value of record[field]) {
   requireThat(typeof value==="string"&&value.trim(),"Enter a name for the new option.");
   const key=optionKey(value);
   let name=canonical.get(key);
   if (!name && previous?.[field]?.includes(value)) name=value;
   if (!name) {
    requireThat(requested.has(key),"This option is no longer active. Select another or explicitly add it.");
    name=value.trim().replace(/\s+/gu," ");
    requireThat(name.length<=150,"Use up to 150 characters for the option name.");
    settings[list].push(name);
    canonical.set(key,name);
   }
   if (list==="products" && canonical.has(key) && !Object.hasOwn(settings.productIds||{},name)) {
    settings.productIds={...settings.productIds,[name]:uuid()};
   }
   selected.add(name);
  }
  record[field]=[...selected];
 }
}

function requireThat(ok,msg){if(!ok)throw Error(msg)}
export function trialCalc(lines){return (lines||[]).map(l=>{const qty=weight(l.qty,l.unit),moq=weight(l.moq,l.unit),truck=weight(l.truck,l.unit),vessel=weight(l.vessel,l.unit);const ready=qty>0&&moq>0&&truck>0&&!!l.grade&&!!l.pack;return {...l,ready,truckloads:ready?Math.ceil(qty/truck):null,minimum:ready?Math.max(qty,moq):null,meets:ready?qty>=moq:null,firstLoadMeets:ready?truck>=moq:null,vesselLoads:ready&&vessel>0?Math.ceil(vessel/truck):null}})}
function log(s,r,u,now,before,reason){s.audit.push({id:uuid(),record:r.id,customer:r.kind==="customer"?r.id:r.customer,at:now,by:u.id,reason:reason||"Created record",changes:Object.fromEntries(Object.keys(r).filter(k=>!["updated","version"].includes(k)&&JSON.stringify(r[k])!==JSON.stringify(before?.[k])).map(k=>[k,[before?.[k]??null,r[k]]]))})}
export function commit(s,u,cmd,now=new Date().toISOString(),completionTask=null){
 requireThat(u?.active,"Workspace access is required.");const today=day(new Date(now),s.settings.timezone);
 const ensureUser=id=>requireThat(s.users.some(x=>x.active&&x.id===id),"Choose an active employee.");
 if(["completeFollowup","completeAssignment"].includes(cmd.action)){
  const t=record(s,cmd.task);
  const related=t&&["support","quotation"].includes(t.kind)&&cmd.action==="completeFollowup";
  requireThat(t&&(t.kind==="task"||related)&&canSee(s,u,t)&&t.owner===u.id&&!t.archived,"Only the assigned employee can complete this follow-up.");
  if(t.kind==="task"&&t.completionActivity&&t.status==="Completed"||related&&t.followupActivity&&t.followedUpDue===t.due)return t.id;
  requireThat(t.version===cmd.version&&(related?dueFollowup(t,today):!["Completed","Cancelled"].includes(t.status)),"This follow-up changed. Reopen it.");
  const a=cmd.values||{};
  requireThat(a.title?.trim()&&a.outcome?.trim()&&typeof a.interaction==="string"&&Number.isFinite(Date.parse(a.interaction))&&["Call","Visit","Meeting","Email","Other"].includes(a.activityType),"Enter the activity, interaction date, summary and deal stage.");
  const activityId=commit(s,u,{values:{kind:"activity",customer:t.customer,owner:u.id,title:a.title,activityType:a.activityType,interaction:a.interaction,outcome:a.outcome,feedback:a.feedback||"",linkedContact:a.linkedContact||"",...(related?{linked:t.id}:{task:t.id})}},now,t);
  if(related){
   const before={...t};Object.assign(t,{followedUpDue:t.due,followupActivity:activityId,updated:now,version:t.version+1});
   log(s,t,u,now,before,"Recorded activity for scheduled follow-up");return t.id;
  }
  const before={...t};Object.assign(t,{status:"Completed",completedAt:now,updated:now,version:t.version+1,completionActivity:activityId});log(s,t,u,now,before,"Completed follow-up and recorded activity");repeatEvaluation(t);return t.id;
 }
 if(cmd.action==="area"){
  requireThat(u.role==="Administrator","Administrator access is required.");
  const area=cmd.values?.title?.trim();
  requireThat(area&&area.length<=100,"Enter an area name of up to 100 characters.");
  requireThat(!salesAreas(s).some(v=>optionKey(v)===optionKey(area)),"This area already exists.");
  s.settings.areas=[...salesAreas(s),area];return;
 }
 if(cmd.action==="folder"){
  requireThat(managed(u),"Manager access is required.");const name=cmd.values.title?.trim();requireThat(name&&name.length<=100,"Enter a folder name (up to 100 characters).");
  const folders=new Set([...defaultFolders,...(s.settings.folders||[])]);requireThat(![...folders].some(v=>optionKey(v)===optionKey(name)),"That folder already exists.");folders.add(name);s.settings.folders=[...folders];return;
 }
 if(cmd.action==="readDocument"){
  const d=record(s,cmd.document);requireThat(d?.kind==="document"&&canSee(s,u,d),"Document unavailable.");
  const receipt=s.receipts.find(r=>r.user===u.id&&r.file===cmd.file&&r.record===d.id&&r.version===(d.docVersion||"1"));
  requireThat(receipt,"Open the file before confirming you have read it.");receipt.readAt=receipt.readAt||now;return d.id;
 }
 if(cmd.action==="renameType"){requireThat(u.role==="Administrator","Administrator access is required.");const from=cmd.values.from,to=cmd.values.to?.trim();requireThat(s.settings.types.includes(from)&&to&&!s.settings.types.includes(to),"Choose an active type and a unique new name.");s.settings.types=s.settings.types.map(t=>t===from?to:t);for(const c of s.records.filter(r=>["customer","activity"].includes(r.kind)&&r.productionTypes?.includes(from))){const b=structuredClone(c);c.productionTypes=c.productionTypes.map(t=>t===from?to:t);c.updated=now;c.version++;log(s,c,u,now,b,"Production type renamed")}for(const seg of s.records.filter(r=>r.kind==="segment"&&r.criteria?.productionType===from))seg.criteria.productionType=to;return}
 if(cmd.action==="settings"){requireThat(u.role==="Administrator","Administrator access is required.");const v=cmd.values;if(cmd.masterBaseline)for(const key of ["types","products"])requireThat(JSON.stringify(cmd.masterBaseline[key])===JSON.stringify(s.settings[key]),"The shared options changed. Reopen configuration to review them before saving.");new Intl.DateTimeFormat("en",{timeZone:v.timezone});for(const k of ["interval","reactivate","escalate"])requireThat(Number.isInteger(+v[k])&&+v[k]>=1&&+v[k]<=365,"Intervals must be between 1 and 365 days.");requireThat(v.stages?.length&&["Dispatch","Receipt"].includes(v.trigger),"Choose a trigger and at least one stage.");const productIds={...(s.settings.productIds||{})};for(const grade of v.products||[])if(!productIds[grade])productIds[grade]=uuid();s.settings={...s.settings,...v,productIds};return}
 if(cmd.action==="user"){requireThat(u.role==="Administrator","Administrator access is required.");let v=cmd.values;requireThat(v.name?.trim()&&/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v.email)&&roles.includes(v.role),"Enter a name, email and valid role.");let match=s.users.find(x=>x.email.toLowerCase()===v.email.toLowerCase());if(match?.id===u.id)requireThat(v.active&&v.role==="Administrator","Keep your administrator access active.");const senior=v.manager??match?.manager??"";
 const area=v.newArea?.trim()||(v.area??match?.area??"");
 if(v.newArea?.trim()&&!salesAreas(s).some(x=>optionKey(x)===optionKey(area)))commit(s,u,{action:"area",values:{title:area}},now);
 const canonical=salesAreas(s).find(x=>area&&optionKey(x)===optionKey(area))||"";
 requireThat(!area||canonical,"Select a configured sales area.");
 requireThat(v.role!=="Sales"||canonical||match&&!match.area,"Choose the employee's sales area.");
 if(senior){
  const leader=s.users.find(p=>p.id===senior&&p.active);
  requireThat(leader&&(director(leader)||leader.role==="Sales manager"&&["Sales","Technical"].includes(v.role)),"Select a senior with the appropriate role.");
  const seen=new Set([match?.id]);let next=leader;
  while(next){requireThat(!seen.has(next.id),"A reporting line cannot form a loop.");seen.add(next.id);next=s.users.find(p=>p.id===next.manager)}
 }
 if(match){for(const c of s.records.filter(r=>r.kind==="customer"&&r.owner===match.id&&!r.area)){
  const before={...c};c.area=match.area||canonical;c.updated=now;c.version++;log(s,c,u,now,before,"Assigned sales area");
 }}
 const profile={name:v.name,role:v.role,active:v.active!==false,phone:v.phone??match?.phone??"",manager:senior,area:canonical};
 if(match)Object.assign(match,profile);else s.users.push({id:uuid(),email:v.email.toLowerCase(),...profile});return}
 const val=structuredClone(cmd.values||{}),old=val.id?record(s,val.id):null;
 requireThat(!val.id||old,"Record unavailable.");const kind=old?.kind||val.kind;requireThat(kinds.includes(kind),"Invalid record type.");
 requireThat(!old||canSee(s,u,old),"Record unavailable.");if(old)requireThat(old.version===cmd.version,"This record changed. Reopen it before saving.");
 const id=old?.id||uuid();let r={...old,...val,id,kind,created:old?.created||now,by:old?.by||u.id,updated:now,version:(old?.version||0)+1};
 if(kind==="order"){
  const validDate=d=>typeof d==="string"&&/^\d{4}-\d{2}-\d{2}$/.test(d)&&Number.isFinite(Date.parse(d))&&new Date(d).toISOString().slice(0,10)===d;
  requireThat(validDate(r.orderDate)&&validDate(r.plannedDispatch)&&r.plannedDispatch>=r.orderDate,"Choose a dispatch date on or after the order date.");
  requireThat(r.material?.trim()&&r.dispatchFrequency?.trim()&&["tonne","kg"].includes(r.priceUnit),"Enter material, dispatch frequency and price unit.");
  requireThat(r.tonnage!=null&&Number.isFinite(+r.tonnage)&&+r.tonnage>0&&r.price!=null&&String(r.price).trim()!==""&&Number.isFinite(+r.price)&&+r.price>=0,"Enter positive tonnage and a valid price.");
  r.title=[r.poReference?.trim(),r.material,r.orderDate].filter(Boolean).join(" · ");
 }
 if(["support","quotation"].includes(kind)){r.followedUpDue=old?.followedUpDue||null;r.followupActivity=old?.followupActivity||null}
 if(kind==="support"){r.type||=supportTypes[0];requireThat(supportTypes.includes(r.type)||old?.type===r.type,"Choose a listed support request type.")}
 if(kind==="activity"){
  delete r.productionTypes;if(old?.productionTypes)r.productionTypes=old.productionTypes;
  if(r.outcome&&r.outcome!==old?.outcome)requireThat(dealStages.includes(r.outcome),"Choose a valid Deal Stage (Cold is applied automatically after 30 days of inactivity).");
 }
 requireThat(r.title?.trim()&&r.title.length<=300,"Enter a title of up to 300 characters.");
 if(old){requireThat(old.customer===r.customer,"Linked customer cannot be changed.");requireThat(!old.archived||managed(u),"Archived record is read-only.")}
 if(r.grade)r.productId=s.settings.productIds?.[r.grade]||r.productId||null;
 if(r.lines)r.lines=r.lines.map(l=>({...l,...(s.settings.productIds?.[l.grade]?{productId:s.settings.productIds[l.grade]}:{})}));
 if(r.customer){const parent=record(s,r.customer);const hasAssignedTask=kind==="activity"&&s.records.some(t=>t.kind==="task"&&!t.archived&&!["Completed","Cancelled"].includes(t.status)&&t.customer===parent?.id&&t.owner===u.id);requireThat(parent?.kind==="customer"&&(canSee(s,u,parent)||completionTask?.customer===parent.id||hasAssignedTask)&&!parent.archived,"Choose an accessible, active customer.")}
 const account=kind==="customer"?r:record(s,r.customer);
 const supplied=typeof r.accountCountry==="string"?r.accountCountry.trim():"";
 delete r.accountCountry;
 if(kind==="customer"&&r.contactName?.trim()&&r.contactName!==old?.contactName){
  requireThat(r.designation?.trim()&&r.phone?.trim(),"Enter the primary contact’s position and phone number.");
 }
 if(kind==="contact"&&!old){
  requireThat(r.designation?.trim()&&r.phone?.trim(),"Enter the person's position and phone number.");
 }
 if(kind==="activity"){
  const selected=r.linkedContact;
  if(selected){
   const primary=selected==="primary:"+r.customer;
   const person=primary?account:record(s,selected);
   if(!old||selected!==old.linkedContact){
    requireThat(primary?canSee(s,u,account)&&account?.contactName?.trim():person?.kind==="contact"&&person.customer===r.customer&&!person.archived&&canSee(s,u,person),"Choose a person at the selected company.");
    r.personMet=primary?account.contactName:person.title;
   }else r.personMet=old.personMet||(primary?account?.contactName:person?.title)||"";
  }else if(old?.personMet)r.personMet=null;else delete r.personMet;
 }
 let materialPrice=false;
 if(kind==="activity")for(const side of ["our","competitor"]){
  const key=side+"AdditionalGrades";
  requireThat(r[key]==null||Array.isArray(r[key]),"Enter each grade and price on a separate row.");
  const rows=discussionRows(r,side);
  for(const row of rows){
   const price=row?.price;
   requireThat(typeof row?.material==="string"&&row.material.trim()&&["number","string"].includes(typeof price)&&String(price).trim()!==""&&Number.isFinite(Number(price))&&Number(price)>=0,"Enter a material name and a valid price for each grade in the price discussion.");
  }
  if(rows.length){
   materialPrice=true;
   r[side+"Material"]=rows[0].material.trim();r[side+"Price"]=rows[0].price;
  }
  if(r[key]!=null)r[key]=rows.slice(1).map(({material,price})=>({material:material.trim(),price}));
 }
 const commercial=["customer","opportunity","trial","quotation","order"].includes(kind);
 const priced=commercial&&r.price!=null&&r.price!=="";
 const previousPrice=old?.price!=null&&old.price!==""&&old.currency;
 const newPrice=priced&&!previousPrice;
 if(newPrice||materialPrice&&!old?.discussionCurrency){
  requireThat(!supplied||!account.country||customerCurrency(supplied)===customerCurrency(account.country),"The customer country changed. Reopen the form to review the price.");
  if(!account.country&&supplied){requireThat(kind!=="customer"&&canSee(s,u,account)&&supplied.length<=100,"Choose a valid customer country.");update(account,{country:supplied},"Added country while recording a price");}
  const currency=customerCurrency(account.country);
  requireThat(currency,"Enter the customer's country to set the price currency.");
  if(newPrice)r.currency=currency;
  if(materialPrice)r.discussionCurrency=currency;
 }else{
  if(commercial){if(priced&&previousPrice)r.currency=previousPrice;else if(old?.currency)r.currency=null;else delete r.currency}
  if(kind==="activity"){if(materialPrice&&old?.discussionCurrency)r.discussionCurrency=old.discussionCurrency;else if(old?.discussionCurrency)r.discussionCurrency=null;else delete r.discussionCurrency}
 }
 if(!["customer","document","segment","report","optionRequest"].includes(kind))requireThat(r.customer,"Choose a customer.");
 if(kind==="comment"&&r.parent){const parent=record(s,r.parent);requireThat(parent?.kind==="comment"&&canSee(s,u,parent),"Comment unavailable.");if(parent.restricted)r.restricted=true}
 if(kind==="sample"&&r.status==="Dispatched")requireThat(r.dispatched,"Enter the actual dispatch date.");
 if(kind==="sample"&&r.status==="Received")requireThat(r.received,"Enter the actual receipt date.");
 if(kind==="trial"&&r.sample){const sample=record(s,r.sample);requireThat(sample?.kind==="sample"&&["Approved","Conditionally approved"].includes(sample.status),"Link a laboratory-approved sample.")}
 if(kind==="activity"&&r.newStage)requireThat(u.role!=="Technical","A sales employee or manager must update the opportunity stage.");
 if(u.role==="Technical")requireThat(["sample","comment","support","activity","task","report","optionRequest","contact"].includes(kind),"This role can update technical work only.");
 if(r.restricted)requireThat(managed(u),"Management access is required.");
 if(kind==="document")requireThat(managed(u),"Publishing and editing documents requires management access.");
 if(!old)r.owner=managed(u)?r.owner||u.id:u.id;
 if(old&&r.owner!==old.owner)requireThat(managed(u),"Only management can reassign records.");
 if(r.owner)ensureUser(r.owner);
 if(u.role==="Sales manager"&&(!old||r.owner!==old.owner))requireThat(canAssign(s,u,r.owner),"Choose yourself or one of your direct reports.");
 if(kind==="customer"){
  const owner=s.users.find(p=>p.id===r.owner);
  r.area=val.area?.trim()||old?.area||owner?.area||"";
  requireThat(!r.area||salesAreas(s).includes(r.area),"Choose a configured sales area.");
  requireThat(inArea(s,u,r)&&(!owner||inArea(s,owner,r)),"Choose an owner who works in this sales area.");
 }
 if(r.customer&&r.owner&&(!old||old.owner!==r.owner))requireThat(inArea(s,s.users.find(p=>p.id===r.owner),record(s,r.customer)),"Choose an employee in the customer's sales area.");
 if(kind==="task"){
  if(old?.assignedBy){
   requireThat(managed(u)&&u.id!==old.owner&&canAssign(s,u,old.owner),"Use Complete task to log the work.");
   requireThat(r.status!=="Completed"&&old.status!=="Completed","The assignee must record the completion activity.");
  }
  r.assignedBy=old?.assignedBy||null;r.completionActivity=old?.completionActivity||null;r.assignedAt=old?.assignedAt||null;
  if(managed(u)&&r.owner!==u.id&&(!old||r.owner!==old.owner)){
   requireThat(canAssign(s,u,r.owner)&&r.due,"Choose a subordinate and a due date.");Object.assign(r,{assignedBy:u.id,assignedAt:now,status:"Open"});
  }
 }
 if(kind==="document"){
  if(old)requireThat(director(u)||old.owner===u.id,"Only the document owner or a director can edit it.");
  if(r.accessMode==="Selected employees")requireThat(r.readers?.length&&r.readers.every(id=>s.users.some(p=>p.id===id)),"Choose at least one employee.");
  if(r.folder)requireThat([...defaultFolders,...(s.settings.folders||[])].includes(r.folder),"Choose a library folder.");
 }

 if(["sample","opportunity","quotation","trial","draft","activity","support","comment"].includes(kind)){
 for(const k of ["opportunity","sample","linked","parent","oppChange","linkedContact"]){if(r[k]&&!(k==="linkedContact"&&kind==="activity"&&(r[k]==="primary:"+r.customer||old?.linkedContact===r[k]))){const p=record(s,r[k]);requireThat(p&&canSee(s,u,p)&&p.customer===r.customer,"Select a linked record belonging to this customer.")}}}
 if(kind==="customer"||kind==="activity")saveEntryChoices(s.settings,r,old,cmd.newOptions);
 if(kind==="customer"){
 if(!managed(u)){requireThat(!old||old.owner===u.id||(old.collaborators||[]).includes(u.id),"Account access required.");requireThat(JSON.stringify(r.collaborators||[])===JSON.stringify(old?.collaborators||[]),"Management assigns collaborators.");}
 for(const employee of r.collaborators||[]){ensureUser(employee);if(!old?.collaborators?.includes(employee))requireThat(inArea(s,s.users.find(p=>p.id===employee),r),"Choose supporting employees in this area.")}
 for(const t of r.productionTypes||[])requireThat(s.settings.types.includes(t)||(old?.productionTypes||[]).includes(t),"Choose a configured production type.");
 if(!old&&!cmd.duplicateConfirmed)requireThat(!s.records.some(x=>x.kind==="customer"&&!x.archived&&(x.title.trim().toLowerCase()===r.title.trim().toLowerCase()||(r.email&&x.email?.toLowerCase()===r.email.toLowerCase())||(r.phone&&x.phone===r.phone))),"Possible duplicate company or contact. Review and explicitly confirm.");
 if(old&&r.owner!==old.owner){requireThat(cmd.transfer&&cmd.reason?.trim(),"Choose how to transfer pending responsibilities and give a reason.");if(cmd.transfer==="Keep existing owners"&&s.records.some(t=>t.customer===r.id&&t.owner===old.owner&&!t.archived))r.collaborators=[...new Set([...(r.collaborators||[]),old.owner])];if(cmd.transfer==="Transfer to new owner"){for(const t of s.records.filter(t=>t.customer===r.id&&t.owner===old.owner&&!t.archived&&["task","sample","support","opportunity","trial","quotation"].includes(t.kind)&&!["Completed","Cancelled","Closed","Resolved","Approved","Rejected","Withdrawn","Accepted","Declined","Successful","Unsuccessful"].includes(t.status)&&!["Lost","Regular supply","First order received"].includes(t.stage))){const b={...t};t.owner=r.owner;t.version++;t.updated=now;log(s,t,u,now,b,cmd.reason)}}}}
 for(const k of ["clay","production","raw","potential","price","qty"])if(r[k]!==undefined&&r[k]!==""&&r[k]!=null){requireThat(Number.isFinite(+r[k])&&Number(r[k])>=0,"Enter a valid nonnegative quantity or price.");if(r[k]!==old?.[k])r[k+"EnteredBy"]=u.id}
 if(kind==="contact"&&!old&&!cmd.duplicateConfirmed){requireThat(!s.records.some(x=>["customer","contact"].includes(x.kind)&&((r.email&&x.email?.toLowerCase()===r.email.toLowerCase())||(r.phone&&x.phone===r.phone))),"Possible duplicate contact. Review and explicitly confirm.")}
 if(kind==="opportunity"){if(["Lost","On hold"].includes(r.stage))requireThat(r.reason?.trim(),"Record the reason for this stage.");if(r.stage!==old?.stage)r.stageSince=now;}
 if(kind==="trial"){for(const field of ["manufacturingDays","shippingDays"])if(r[field]!=null&&r[field]!=="")requireThat(Number.isInteger(+r[field])&&Number(r[field])>=0,"Lead times must be nonnegative whole days.");requireThat(r.lines?.length,"Add a separate line for each grade.");requireThat(new Set(r.lines.map(l=>l.grade)).size===r.lines.length,"Use one line per grade.");for(const l of r.lines)requireThat(l.grade,"Choose a grade on each line.");if(r.status==="Confirmed"){const cal=trialCalc(r.lines);requireThat(cal.every(l=>l.ready&&l.meets&&(!r.firstTruck||(l.firstLoadMeets&&Number(l.qty)>=Number(l.truck)))&&Number(l.vessel)>0)&&r.destination&&r.manufacturingDays!==""&&r.manufacturingDays!=null&&r.shippingDays!==""&&r.shippingDays!=null&&r.confirmation?.trim(),"Complete the grade, MOQ, packaging, logistics, lead times and customer confirmation first.")}}
 if(old&&["stage","relationship","conversion","price"].some(k=>old[k]!==r[k]))requireThat(cmd.reason?.trim(),"Explain the change for the audit history.");
 function update(target,changes,reason){const before={...target};Object.assign(target,changes,{updated:now,version:target.version+1});log(s,target,u,now,before,reason)}
 if(kind==="activity"&&!old){
 requireThat(r.interaction&&r.activityType,"Choose an interaction date and type.");
 const c=record(s,r.customer);const changes={};if(r.newRelationship&&r.newRelationship!==c.relationship)Object.assign(changes,{relationship:r.newRelationship,relationshipAssessed:now,relationshipReason:cmd.reason,relationshipBy:u.id});if(r.newConversion&&r.newConversion!==c.conversion)Object.assign(changes,{conversion:r.newConversion,conversionAssessed:now,conversionReason:cmd.reason,conversionBy:u.id});
 if(Object.keys(changes).length||r.newStage)requireThat(cmd.reason?.trim(),"Explain the rating or stage change.");
 if(Object.keys(changes).length)update(c,changes,cmd.reason);
 if(r.newStage){const o=record(s,r.oppChange);requireThat(o?.kind==="opportunity"&&s.settings.stages.includes(r.newStage),"Choose an opportunity and stage.");update(o,{stage:r.newStage,stageSince:now,reason:cmd.reason},cmd.reason)}}
 if(kind==="activity"){
  const c=record(s,r.customer);
  if(c&&!c.archived){
   const nextDealStage=dealStages.includes(r.outcome)?r.outcome:(!old&&c.dealStage===coldDealStage?"Contacted":null);
   if(nextDealStage&&c.dealStage!==nextDealStage)update(c,{dealStage:nextDealStage},"Updated deal stage from activity");
  }
 }
 if(old&&kind==="task"&&(old.due!==r.due||["Snoozed","Rescheduled"].includes(r.status)))requireThat(cmd.reason?.trim(),"Give a reason for rescheduling.");
 if(kind==="draft"&&["Sent","Customer-confirmed"].includes(r.status))requireThat(r.evidence?.trim(),"Record the actual communication reference or customer confirmation.");
 if(old)Object.assign(old,r);else s.records.push(r);log(s,r,u,now,old?cmd._before:undefined,cmd.reason||(!old?"Created record":"Updated record"));
 function task(source,key,title,due,owner){let t=s.records.find(t=>t.kind==="task"&&t.source===source.id&&t.taskKey===key&&!t.archived&&!["Completed","Cancelled"].includes(t.status));if(t)return t;t={kind:"task",id:uuid(),title,customer:source.customer,owner,source:source.id,taskKey:key,status:"Open",due,created:now,updated:now,by:u.id,version:1};s.records.push(t);log(s,t,u,now,null,"Follow-up created");return t}
 if(kind==="activity"&&!old&&r.next&&r.due){requireThat(canAssign(s,u,r.nextOwner||r.owner),"Choose yourself or a direct report for the next action.");ensureUser(r.nextOwner||r.owner);requireThat(canSee(s,s.users.find(x=>x.id===(r.nextOwner||r.owner)),record(s,r.customer)),"The next-action owner needs access to this account.");task(r,"next",r.next,r.due,r.nextOwner||r.owner)}
 if(kind==="sample"){
 const date=s.settings.trigger==="Receipt"?r.received:r.dispatched;
 const done=["Closed","Withdrawn","Approved","Rejected","Conditionally approved","Retest required"].includes(r.status)||r.archived;
 if(done){for(const t of s.records.filter(t=>t.source===r.id&&t.taskKey==="evaluation"&&!["Completed","Cancelled"].includes(t.status)))update(t,{status:"Cancelled"},"Sample evaluation resolved");
 if(!r.archived&&["Approved","Conditionally approved","Retest required"].includes(r.status)&&!s.records.some(t=>t.source===r.id&&t.taskKey===r.status))task(r,r.status,r.status==="Retest required"?"Arrange sample retest":"Plan commercial next step",r.due||today,r.owner);}
 else if(date)task(r,"evaluation","Follow up on "+r.title,addDays(date,s.settings.interval),r.owner)}
 function repeatEvaluation(r){if(r.kind==="task"&&r.status==="Completed"&&r.taskKey==="evaluation"&&!r.archived){const sm=record(s,r.source);if(sm&&!sm.archived&&!["Approved","Rejected","Closed","Withdrawn","Retest required","Conditionally approved"].includes(sm.status))task(sm,"evaluation","Follow up on "+sm.title,addDays(today,s.settings.interval),sm.owner)}}
 repeatEvaluation(r);
 if(kind==="task"&&r.status==="Completed"&&cmd._before?.status!=="Completed")r.completedAt=now;
 if(kind==="sample"&&!r.reference)r.reference="SM-"+r.id.slice(0,8).toUpperCase();
 if(kind==="customer"){for(const [key,reason,by,at] of [["relationship","relationshipReason","relationshipBy","relationshipAssessed"],["conversion","conversionReason","conversionBy","conversionAssessed"]])if(r[key]&&r[key]!=="Not yet assessed"&&r[key]!==cmd._before?.[key]){r[reason]=cmd.reason||r[reason];r[by]=u.id;r[at]=now}}
 if(kind==="customer"&&cmd.people?.length){
  requireThat(Array.isArray(cmd.people)&&cmd.people.length<=100,"Enter up to 100 company contacts at a time.");
  for(const person of cmd.people){
   const {title,designation,phone,email,whatsapp,notes}=person;
   commit(s,u,{values:{kind:"contact",customer:id,title,designation,phone,email,whatsapp,notes},duplicateConfirmed:cmd.duplicateConfirmed},now);
  }
 }
 if(kind==="activity"&&!old&&!completionTask&&r.customer){
  const actDay=(r.interaction||now).slice(0,10);
  const cutoff=actDay>today?actDay:today;
  const wanted=Array.isArray(cmd.completeTasks)?new Set(cmd.completeTasks):null;
  const eligible=s.records.filter(t=>!t.archived&&t.customer===r.customer&&(t.owner===u.id||t.owner===r.owner||(t.kind==="support"&&t.by===u.id)||(wanted&&managed(u)))&&((t.kind==="task"&&!["Completed","Cancelled"].includes(t.status))||(["support","quotation"].includes(t.kind)&&dueFollowup(t,cutoff))));
  const toComplete=eligible.filter(t=>wanted?wanted.has(t.id):(t.kind==="task"?(t.due&&t.due<=cutoff):true));
  const completedIds=[];
  for(const t of toComplete){
   const before={...t};
   if(t.kind==="task"){
    Object.assign(t,{status:"Completed",completedAt:now,updated:now,version:t.version+1,completionActivity:id});
    log(s,t,u,now,before,"Completed automatically with linked activity");
    repeatEvaluation(t);
   }else{
    Object.assign(t,{followedUpDue:t.due,followupActivity:id,updated:now,version:t.version+1});
    log(s,t,u,now,before,"Recorded activity for scheduled follow-up");
   }
   completedIds.push(t.id);
  }
  if(completedIds.length){
   r.completedTasks=completedIds;
   const first=record(s,completedIds[0]);
   if(first?.kind==="task"&&!r.task)r.task=first.id;
   else if(first&&!r.linked)r.linked=first.id;
  }
 }
 Object.assign(record(s,id),r);return id;
}
export function apply(s,u,cmd,now){const copy=structuredClone(s);cmd={...cmd,_before:structuredClone(record(s,cmd.values?.id)||null)};const id=commit(copy,u,cmd,now);return {state:copy,id}}
export function scheduledWork(s,now=new Date().toISOString()){
 const date=day(new Date(now),s.settings.timezone),clock=new Intl.DateTimeFormat("en-GB",{timeZone:s.settings.timezone,hour:"2-digit",minute:"2-digit",hourCycle:"h23"}).format(new Date(now));const actor={id:"system"};let reminders=0,reports=0,reactivations=0,cold=0;
 const coldCutoff=addDays(date,-30);
 const lastActivityByCustomer=new Map();
 for(const a of s.records){
  if(a.kind!=="activity"||a.archived||!a.customer)continue;
  const d=(a.interaction||a.created||"").slice(0,10);
  if(d&&(!lastActivityByCustomer.has(a.customer)||d>lastActivityByCustomer.get(a.customer)))lastActivityByCustomer.set(a.customer,d);
 }
 for(const c of s.records){
  if(c.kind!=="customer"||c.archived)continue;
  const lastDate=lastActivityByCustomer.get(c.id)||(c.created||"").slice(0,10);
  if(lastDate&&lastDate<=coldCutoff&&c.dealStage!==coldDealStage){
   const before={...c};c.dealStage=coldDealStage;c.updated=now;c.version=(c.version||1)+1;
   log(s,c,actor,now,before,"Marked Cold after 30 days of inactivity");cold++;
  }
 }
 for(const t of s.records.filter(r=>r.kind==="task"&&r.taskKey==="evaluation"&&!r.archived&&!["Completed","Cancelled"].includes(r.status)&&r.due<=date)){const sample=record(s,t.source);if(!sample||sample.archived||["Approved","Conditionally approved","Rejected","Retest required","Closed","Withdrawn"].includes(sample.status))continue;
 const elapsed=Math.round((Date.parse(date)-Date.parse(t.due))/86400000),cycle=addDays(t.due,Math.floor(elapsed/s.settings.interval)*s.settings.interval);if(t.reminderCycle===cycle)continue;
 const before={...t};t.reminderCycle=cycle;t.remindedAt=now;t.escalated=elapsed>=Number(s.settings.escalate);t.version++;t.updated=now;log(s,t,actor,now,before,t.escalated?"Overdue sample follow-up escalated":"In-app sample reminder available");reminders++}
 const reportDay=clock>=s.settings.emailTime?date:addDays(date,-1);
 for(const u of s.users.filter(u=>u.active)){if(s.records.some(r=>r.kind==="report"&&r.owner===u.id&&r.reportDate===reportDay))continue;
 const r={id:uuid(),kind:"report",title:"Daily report · "+reportDay,reportDate:reportDay,owner:u.id,by:"system",consolidated:false,status:"Prepared for review",created:now,updated:now,version:1};s.records.push(r);reports++}
 // A future order connector supplies these fields only after a complete, verified synchronization.
 const feed=s.orderFeed;if(feed?.complete&&feed.verifiedAt&&feed.validThrough>=date){for(const c of s.records.filter(r=>r.kind==="customer"&&!r.archived&&r.status==="Regular customer"&&!r.paused&&!r.seasonal)){
 const history=feed.accounts?.[c.id];if(!history?.matched||!history.lastOrder||history.lastOrder>date)continue;const due=addDays(history.lastOrder,Number(c.reorderInterval||s.settings.reactivate));if(due>date)continue;
 if(s.records.some(t=>t.kind==="task"&&t.customer===c.id&&t.taskKey==="reactivation"&&(t.orderAnchor===history.lastOrder||!["Completed","Cancelled"].includes(t.status))))continue;
 const r={id:uuid(),kind:"task",customer:c.id,title:"Review customer reorder requirements",owner:c.owner,by:"system",due,status:"Open",taskKey:"reactivation",orderAnchor:history.lastOrder,created:now,updated:now,version:1};s.records.push(r);log(s,r,actor,now,null,"Verified order interval reached");reactivations++}}
 return {reminders,reports,reactivations,cold}
}
