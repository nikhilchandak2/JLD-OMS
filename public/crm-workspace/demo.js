import {emptyState,day,addDays,stages,customerStates} from "./core.js";
export function demoData(){const s=emptyState(),today=day(),iso=(n,h=10)=>addDays(today,n)+"T"+String(h).padStart(2,"0")+":20:00+05:30";s.users=[["demo-admin","Mira Shah","Administrator"],["demo-sales","Arun Mehta","Sales"],["demo-sales2","Neha Rao","Sales"],["demo-tech","Dev Patel","Technical"]].map(([id,name,role])=>({id,name,role,active:true,email:id+"@example.invalid"}));s.settings.types=["Ceramic tiles","Sanitaryware","Tableware","Refractories"];s.settings.products=["Demo grade A","Demo grade B","Demo grade C"];
 const prefixes=["Northfield","Amberline","Stonebrook","Meridian","Eastmere","Silver Ridge","Cedarstone","Westvale","Bluecrest","Crownfield","Terracotta","Crestline"];const suffixes=["Ceramics","Vitrified Works","Clay Industries","Materials"];const loc=["Morbi","Jaipur","Khurja","Ahmedabad"];const add=(kind,id,title,data)=>{let r={kind,id,title,created:iso(-8),updated:iso(-2),owner:"demo-sales",by:"demo-admin",version:1,...data};s.records.push(r);return r};
 for(let i=0;i<36;i++){const c=add("customer","c"+i,prefixes[i%12]+" "+suffixes[Math.floor(i/12)],{owner:s.users[i%2+1].id,collaborators:i%3===0?["demo-tech"]:[],city:loc[i%4],region:["Gujarat","Rajasthan","Uttar Pradesh","Gujarat"][i%4],status:customerStates[i%5],productionTypes:[s.settings.types[i%4]],relationship:["Good","Excellent","Okay","Not yet assessed"][i%4],conversion:["Moderate","Easy","Difficult","Not yet assessed"][i%4],grade:s.settings.products[i%3],clay:String(12+(i*17)%90),clayUnit:"t",clayBasis:"Estimated",claySource:"Illustrative employee estimate",created:iso(-((i*11)%75)),notes:"Illustrative account for the demonstration workspace."});
 if(i<24)add("opportunity","o"+i,["Factory evaluation","Material qualification","Commercial supply trial","New application review"][i%4],{customer:c.id,owner:c.owner,grade:c.grade,stage:stages[[0,1,2,0,1,3,4,5,6,7,8,9,10,11,12][i%15]],stageSince:iso(-i%12),due:addDays(today,i%8-3),next:"Review the next requirement",created:iso(-i%27)});
 if(i<16)add("sample","s"+i,"Evaluation sample "+String(i+1).padStart(2,"0"),{reference:"DEMO-S"+String(101+i),customer:c.id,owner:c.owner,opportunity:"o"+i,grade:c.grade,qty:"2",unit:"kg",status:i<10?"Awaiting evaluation":i<14?"Approved":"Retest required",dispatched:addDays(today,-(i%12+2)),purpose:"Customer laboratory evaluation",due:addDays(today,i%4-2),created:iso(-i%18)});
 if(i<13)add("task","t"+i,["Request laboratory feedback","Confirm trial requirements","Follow up on quotation","Schedule a factory visit","Review sample results","Confirm sample receipt"][i%6],{customer:c.id,owner:c.owner,status:"Open",due:addDays(today,i<3?-i-1:i<8?0:i-7),taskKey:i%3===0?"evaluation":"next",source:i%3===0?"s"+i:"o"+i});
 }
 const types=["Call","Visit","Meeting","Email"];const desc=["Reviewed production requirements","Discussed the next factory trial","Requested laboratory feedback","Shared the sample evaluation plan","Confirmed the next visit","Reviewed packaging requirements"];
 for(let i=0;i<109;i++){const c=s.records.find(r=>r.id==="c"+i%36);const n=(i*7+Math.floor(i/9)*3)%38;add("activity","a"+i,desc[i%6],{activityType:types[i%9<5?0:i%9<8?1:i%2+2],customer:c.id,owner:c.owner,by:c.owner,interaction:iso(-n,9+i%9).slice(0,16),created:iso(-n,9+i%9),outcome:"Recorded customer feedback",feedback:"Evaluation discussion recorded in this demonstration."})}
 for(let i=0;i<4;i++)add("support","rq"+i,["Review laboratory findings","Confirm packaging options","Support the next customer visit","Review commercial terms"][i],{customer:"c"+i,type:i%2?"Pricing or commercial approval":"Technical support",priority:i===0?"High":"Normal",due:addDays(today,i-1),status:i<2?"Open":"In progress",team:i%2?"Management":"Technical"});
 return s}

export function teamDemo(s){
 if(s.demoTeamVersion)return areaDemo(s);
 s.demoTeamVersion=1;s.receipts??=[];
 s.users.push({id:"demo-manager",name:"Isha Sen",role:"Sales manager",active:true,email:"demo-manager@example.invalid"});
 for(const p of s.users.filter(p=>p.role==="Sales"))p.manager="demo-manager";
 const now=new Date().toISOString(),date=day();
 const add=(kind,id,title,values)=>s.records.push({kind,id,title,by:"demo-admin",owner:"demo-manager",created:now,updated:now,version:1,...values});
 add("task","demo-brief","Review the customer's trial plan",{customer:"c0",assignedBy:"demo-admin",assignedAt:now,status:"Open",due:date});
 add("task","demo-field-visit","Record feedback from the factory visit",{customer:"c0",owner:"demo-sales",assignedBy:"demo-manager",assignedAt:now,status:"Open",due:date});
 add("document","demo-field-guide","Field visit training notes",{folder:"Training",docVersion:"1",status:"Approved/current",audience:["Sales","Sales manager","Administrator"],owner:"demo-admin",notes:"Demonstration training document."});
 s.files.push({id:"demo-guide-file",record:"demo-field-guide",name:"Demo field visit notes.txt",type:"text/plain",size:138,created:now,by:"demo-admin"});
 return areaDemo(s);
}

function areaDemo(s){
 if(s.demoAreasVersion)return peopleDemo(s);
 s.demoAreasVersion=1;
 const now=new Date().toISOString(),today=day();
 for(const p of s.users.filter(p=>p.id.startsWith("demo-")&&p.role!=="Administrator"))p.area="Gujarat";
 const manager=s.users.find(p=>p.id==="demo-manager");if(manager)manager.manager="demo-admin";
 s.users.push({id:"demo-north",name:"Sana Kapoor",role:"Sales",manager:"demo-admin",area:"North India",active:true,email:"demo-north@example.invalid"});
 for(const c of s.records.filter(r=>r.kind==="customer"&&/^c\d+$/.test(r.id))){
  if(c.city==="Khurja"&&Number(c.id.slice(1))>=12){
   c.area="North India";c.owner="demo-north";c.collaborators=[];
   for(const r of s.records.filter(r=>r.customer===c.id)){if(r.by===r.owner)r.by=c.owner;r.owner=c.owner}
  }else c.area="Gujarat";
 }
 for(const [n,owner,customer] of [[7,"demo-sales","c0"],[5,"demo-sales2","c1"],[3,"demo-manager","c0"],[4,"demo-north","c14"]]){
  for(let i=0;i<n;i++)s.records.push({id:"demo-done-"+owner+"-"+i,kind:"task",title:"Confirm sample evaluation",customer,owner,by:owner,status:"Completed",version:1,created:now,updated:now,completedAt:now,due:today});
 }
 for(const r of s.records.filter(r=>r.kind==="support"&&r.type==="Pricing or commercial approval"))r.type="Manager support";
 s.records.push({kind:"order",id:"demo-order",title:"Demo grade A · "+today,customer:"c0",owner:"demo-sales",by:"demo-sales",material:"Demo grade A",tonnage:"24",orderDate:today,plannedDispatch:addDays(today,7),dispatchFrequency:"One-time",price:"3000",currency:"INR",priceUnit:"tonne",poReference:"DEMO-101",created:now,updated:now,version:1});
 return peopleDemo(s);
}

function peopleDemo(s){
 if(s.demoPeopleVersion)return s;
 s.demoPeopleVersion=1;
 for(const c of s.records.filter(r=>r.kind==="customer"&&/^c\d+$/.test(r.id)))c.country||="India";
 const c=s.records.find(r=>r.id==="c0");
 if(c)for(const [id,title,designation] of [["demo-purchase","Kavita Patel","Purchase head"],["demo-technical","Amit Shah","Technical head"]]){
  s.records.push({id,kind:"contact",customer:c.id,owner:c.owner,by:c.owner,title,designation,email:id+"@example.invalid",created:c.created,updated:c.updated,version:1});
 }
 return s;
}
