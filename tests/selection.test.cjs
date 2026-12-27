const vm=require('node:vm'),fs=require('node:fs');
let app,pending=[],submitted=[],bad=0;
const ctx={window:{},comConfig:{},comPagination:{},document:{getElementById(){}},URLSearchParams,
  Vue:function(o){app=Object.assign(this,o.data(),o.methods,{$mount(){},$message:{error(){},warning(){},success(){}}})},
  Axios:{get:(url,options)=>new Promise((resolve,reject)=>pending.push({resolve,reject}))}};
vm.runInNewContext(fs.readFileSync((process.env.SIX_PACKAGE_ROOT || __dirname+'/../public/plugins/addon/six_resource')+'/template/admin/js/six_resource.js','utf8'),ctx);
ctx.window.onload();
app.assign=true;
app.api=async (path,data)=>{if(path==='allocate')submitted.push(data);return {}};
function reply(p,id){p.resolve({data:{status:200,data:{list:[{id,client_id:10*id,status:'Active'}]}}})}
function start(k){app.hostKeyword=k;return app.searchHosts()}
function check(name,ok){console.log('CHECK',name,ok?'PASS':'FAIL','keyword',app.hostKeyword,'rows',app.hosts.map(h=>h.id),'selected',app.assignment.host_id,'submitted',submitted.map(x=>x.host_id));if(!ok)bad++}
(async()=>{
 app.openAssign('local',{id:1,ip:'192.0.2.1'});
 let a=start('A'),b=start('B');reply(pending[1],2);await b;app.assignment.host_id=2;
 reply(pending[0],1);await a;check('reverse_response',app.hosts[0]?.id===2&&app.assignment.host_id===2);
 let c=start('C');app.openRelease('local',{id:3,host_id:33,ip:'192.0.2.3'});reply(pending[2],3);await c;
 check('release_dialog',app.assignment.host_id===33);
 app.openAssign('local',{id:4,ip:'192.0.2.4'});
 let d=start('D');reply(pending[3],4);await d;app.assignment.host_id=4;
 let e=start('E');pending[4].reject(Error('offline'));await e;await app.submitAssignment();
 check('failed_search',!app.hosts.length&&!app.assignment.host_id&&!submitted.length);
 app.openAssign('local',{id:5,ip:'192.0.2.5'});let f=start('F');reply(pending[5],5);await f;app.assignment.host_id=5;
 await app.submitAssignment();check('normal',submitted.at(-1)?.host_id===5&&submitted.at(-1)?.client_id===50);
 process.exitCode=bad;
})().catch(e=>{console.error(e);process.exitCode=10});
