'use strict';
// Deliberately no page caching: authenticated pages and CSRF tokens stay private.
self.addEventListener('push',event=>{
  let data={};try{data=event.data.json();}catch{}
  const target=new URL(data.path||'dashboard.php#supporter-cheers',self.registration.scope);
  if(target.origin!==self.location.origin||!target.href.startsWith(self.registration.scope))return;
  event.waitUntil(self.registration.showNotification(data.title||'LLU 27 – Supporter Zone',{body:data.body||'Deine Supporter feuern dich an!',icon:new URL('assets/icon-192.png',self.registration.scope).href,tag:data.tag||'llu27-cheer',data:{url:target.href}}));
});
self.addEventListener('notificationclick',event=>{
  event.notification.close();
  const target=new URL(event.notification.data?.url||'dashboard.php#supporter-cheers',self.registration.scope);
  if(target.origin!==self.location.origin||!target.href.startsWith(self.registration.scope))return;
  const url=target.href;
  event.waitUntil(clients.matchAll({type:'window',includeUncontrolled:true}).then(async list=>{for(const client of list){if(client.url.startsWith(self.registration.scope)){await client.navigate(url);return client.focus();}}return clients.openWindow(url);}));
});
