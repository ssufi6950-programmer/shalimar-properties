(()=>{'use strict';
 const root=document;
 const project=document.getElementById('projectSlug');
 const mappingInfo=document.getElementById('mapLabMappingInfo');
 const mappings=[...root.querySelectorAll('.map-lab-project-mapping')];
 function showMappings(){if(!project||!mappingInfo)return;const slug=project.value;let visible=0;mappings.forEach(node=>{const show=!!slug&&node.dataset.project===slug;node.classList.toggle('is-visible',show);if(show)visible++;});mappingInfo.textContent=slug?(visible?`${visible} saved mapping${visible===1?'':'s'} shown below. These are local records; no ERP request was made.`:'No local ERP head/subhead mapping is recorded for this project.'):'Choose a project to view its saved head/subhead mappings.';}
 project?.addEventListener('change',showMappings);showMappings();
 root.querySelectorAll('[data-confirm-archive]').forEach(form=>form.addEventListener('submit',event=>{if(!window.confirm('Archive this record? Its file or history will be retained.'))event.preventDefault();}));
 root.querySelectorAll('[data-map-lab-upload]').forEach(form=>form.addEventListener('submit',event=>{const file=form.querySelector('input[type=file]')?.files?.[0];if(!file)return;const ext=file.name.split('.').pop().toLowerCase();const limits={jpg:15,jpeg:15,png:15,webp:15,pdf:30,glb:100};if(!Object.prototype.hasOwnProperty.call(limits,ext)){event.preventDefault();window.alert('Choose PDF, JPEG, PNG, WebP or GLB.');return;}if(file.size>limits[ext]*1024*1024){event.preventDefault();window.alert(`This file is larger than the ${limits[ext]} MB ${ext.toUpperCase()} limit.`);}}));
})();
