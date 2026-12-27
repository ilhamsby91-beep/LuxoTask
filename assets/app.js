document.addEventListener('DOMContentLoaded',()=>{
 if(window.lucide)lucide.createIcons();
 const menu=document.getElementById('menuBtn'),side=document.getElementById('sidebar');
 if(menu&&side)menu.addEventListener('click',()=>side.classList.toggle('open'));
 document.querySelectorAll('[data-modal]').forEach(b=>b.addEventListener('click',()=>document.getElementById(b.dataset.modal)?.classList.add('show')));
 document.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>b.closest('.modal')?.classList.remove('show')));
 document.querySelectorAll('.modal').forEach(m=>m.addEventListener('click',e=>{if(e.target===m)m.classList.remove('show')}));
 document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelectorAll('.modal.show').forEach(m=>m.classList.remove('show'))});
 document.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(b.dataset.copy);b.textContent='Tersalin';}catch(e){b.textContent=b.dataset.copy;}}));
 document.querySelectorAll('[data-edit]').forEach(b=>b.addEventListener('click',()=>{
  const modal=document.getElementById('taskModal');if(!modal)return;
  document.getElementById('taskModalTitle').textContent='Edit Tugas';
  document.getElementById('taskId').value=b.dataset.edit;
  document.getElementById('taskTitle').value=b.dataset.title;
  document.getElementById('taskDescription').value=b.dataset.desc;
  document.getElementById('taskAssignee').value=b.dataset.assignee;
  document.getElementById('taskPriority').value=b.dataset.priority;
  document.getElementById('taskStatus').value=b.dataset.status;
  document.getElementById('taskDeadline').value=b.dataset.deadline;
  modal.classList.add('show');
 }));
 const toast=document.getElementById('toast');
 if(toast&&new URLSearchParams(location.search).has('saved')){toast.textContent='Perubahan berhasil disimpan';toast.classList.add('show');}
});