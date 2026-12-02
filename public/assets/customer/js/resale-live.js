(() => {
 'use strict';
 const form=document.querySelector('#liveResaleWizard');if(!form)return;
 const $=selector=>form.querySelector(selector), $$=selector=>[...form.querySelectorAll(selector)];
 const isRent=form.dataset.purpose==='rent',price=$(isRent?'[name=monthly_rent]':'[name=asking_price]'),remarks=$('[name=remarks]'),agency=$('[name=agency_erp_link_id]'),confirm=$('#liveConfirmListing'),next=$('[data-live-wizard-next]'),back=$('[data-live-wizard-back]'),error=$('[data-live-wizard-error]');
 const labels={self_sell:'Direct Owner',shalimar_agent:'Through Shalimar Agent',authorized_agency:'Through Authorized Agency'};let step=1,sending=false,uploading=false;const initial=JSON.parse(document.querySelector('#resaleInitialDraft')?.textContent||'{}');const retainedRental={...(initial.rental||{})},retainedNegotiable=initial.negotiable===true,retainedPhotos=Array.isArray(initial.photos)?initial.photos:[];const draftKey='smp-resale-draft:'+window.CustomerPortal.customerId+':'+form.dataset.submissionKey;let restoredStep=1;try{const saved=JSON.parse(sessionStorage.getItem(draftKey)||'null');if(saved&&saved.expires>Math.floor(Date.now()/1000)){Object.assign(initial,saved.draft);restoredStep=Math.min(3,Math.max(1,Number(saved.step)||1));document.querySelector('[data-draft-restored]').hidden=false;}else sessionStorage.removeItem(draftKey);}catch{}let photos=isRent?retainedPhotos:(Array.isArray(initial.photos)?initial.photos:[]);const negotiable=$('[name=negotiable]'),publicEmail=$('[name=public_email]');
 const isNegotiable=()=>isRent?retainedNegotiable:!!negotiable?.checked;
 const method=()=>$('[name=selling_method]:checked')?.value||'',digits=()=>price.value.replace(/,/g,''),money=()=>digits()?'PKR '+Number(digits()).toLocaleString('en-PK')+(isRent?' / month':'')+(!isRent&&isNegotiable()?' - Negotiable':''):'Not set yet';
 function issue(text){error.textContent=text;error.hidden=!text;}
 function rental(){return isRent?{...retainedRental,monthly_rent:digits()}:null;}
 function saveDraft(){try{sessionStorage.setItem(draftKey,JSON.stringify({expires:Number(form.dataset.reviewExpires),step,draft:{rental:rental(),asking_price:digits(),negotiable:isNegotiable(),remarks:remarks.value,selling_method:method(),agency_erp_link_id:agency.value,public_contact:$('[name=public_contact]').value,public_email:publicEmail.value,photos}}));}catch{}}
 form.addEventListener('input',saveDraft);form.addEventListener('change',saveDraft);
 function representative(){return method()==='self_sell'?'':method()==='shalimar_agent'?'Assigned by Admin after review':agency.selectedOptions[0]?.textContent||'Not selected';}
 function summary(){
  $('[data-live-agent-panel]').hidden=method()!=='shalimar_agent';$('[data-live-agency-panel]').hidden=method()!=='authorized_agency';
  $('[data-live-self-panel]').hidden=method()!=='self_sell';publicEmail.disabled=method()!=='self_sell';
  $('[data-live-price-words]').textContent=money();$('[data-live-summary-price]').textContent=money();$('[data-live-review-price]').textContent=money();$('[data-live-summary-method]').textContent=labels[method()]||'Not selected yet';$('[data-live-review-method]').textContent=labels[method()]||'';const person=representative();$('[data-live-review-person]').textContent=person;$('[data-live-review-person-row]').hidden=method()==='self_sell'||!method();$('[data-live-review-remarks]').textContent=remarks.value;$('[data-live-review-description-row]').hidden=!remarks.value.trim();
 }
 function show(value){step=Math.max(1,Math.min(3,value));$$('[data-live-wizard-step]').forEach(panel=>panel.hidden=Number(panel.dataset.liveWizardStep)!==step);$('[data-live-wizard-position]').textContent='Step '+step+' of 3: '+(step===1?(isRent?'Monthly Rent and Description':'Sale Price'):step===2?'Listing Method':'Review');next.textContent=step===3?'Verify & Submit Listing':'Continue';next.setAttribute('aria-label',step===3?'Verify and submit listing':'Continue');back.textContent=step===1?'Cancel':'Back';issue('');summary();saveDraft();}
 function validate(){if(uploading)return 'Wait for your photos to finish uploading.';if(step>=1&&!/^[1-9][0-9]{0,11}$/.test(digits()))return 'Enter a valid '+(isRent?'monthly rent':'asking sale price')+' between PKR 1 and 999,999,999,999.';if(step>=1&&isRent&&!remarks.value.trim())return 'Add a description for the rental property.';if(step>=2&&method()==='self_sell'&&!$('[name=public_contact]').value.trim())return 'Enter the public contact mobile you want customers to use.';if(step>=2&&!labels[method()])return 'Choose a selling method.';if(step>=2&&method()==='authorized_agency'&&!agency.value)return 'Choose an external authorized agency.';if(step>=2&&method()==='self_sell'&&publicEmail.value.trim()&&!publicEmail.validity.valid)return 'Enter a valid public contact email address.';if(step===3&&!confirm.checked)return 'Confirm the property details, price and representative before submitting.';return '';}
 price.addEventListener('input',()=>{const raw=price.value.replace(/\D/g,'').slice(0,12);price.value=raw?Number(raw).toLocaleString('en-US'):'';confirm.checked=false;summary();});
 remarks.addEventListener('input',()=>{confirm.checked=false;summary();});
 $('[name=public_contact]').addEventListener('input',()=>{confirm.checked=false;});publicEmail.addEventListener('input',()=>{confirm.checked=false;summary();});
 $$('[name=selling_method]').forEach(input=>input.addEventListener('change',()=>{agency.value='';if(window.jQuery?.fn.select2)window.jQuery([agency]).trigger('change.select2');confirm.checked=false;summary();issue('');}));
 negotiable?.addEventListener('change',()=>{confirm.checked=false;summary();});
 [agency].forEach(select=>select.addEventListener('change',()=>{confirm.checked=false;summary();issue('');}));
 back.addEventListener('click',()=>{if(sending)return;if(step>1)show(step-1);else location.href=form.dataset.returnUrl||window.CustomerPortal.routes.property;});
 next.addEventListener('click',()=>{if(sending)return;const message=validate();if(message){issue(message);return;}if(step<3)show(step+1);else form.requestSubmit();});
 form.addEventListener('submit', async event => {
  event.preventDefault();
  if (sending || uploading) return;
  if (step !== 3) { next.click(); return; }
  const message = validate();
  if (message) { issue(message); return; }
  sending = true;
  next.disabled = true;
  back.disabled = true;
  next.textContent = 'Verifying and submitting...';
  issue('');
  try {
   const response = await window.CustomerPortalRequest(form.dataset.endpoint, {
    listing_purpose: form.dataset.purpose || 'sale', reference: form.dataset.reference,
    submission_key: form.dataset.submissionKey, asking_price: isRent ? undefined : digits(),
    rental: rental(), negotiable: isNegotiable(), photos: photos.map(photo => photo.id),
    remarks: remarks.value, selling_method: method(), 
    agency_erp_link_id: agency.value, public_contact: $('[name=public_contact]').value,
    public_email: publicEmail.value, confirmed: confirm.checked,
   });
   if (typeof response.redirect !== 'string' || !response.redirect) {
    throw new Error('Submission confirmation was not received. Retry submission.');
   }
   try { sessionStorage.removeItem(draftKey); } catch {}
   location.href = response.redirect;
  } catch (failure) {
   issue(failure.message);
   next.textContent = 'Verify & Submit Listing';
   next.disabled = false;
   back.disabled = false;
   sending = false;
  }
 });
 function paintPhotos(){
  const root=$('[data-photo-items]');if(!root)return;root.replaceChildren();photos.forEach((photo,index)=>{const card=document.createElement('div');card.className='border rounded p-2';const image=document.createElement('img');image.src=photo.url;image.alt='Property photo '+(index+1);image.width=110;image.height=85;image.style.objectFit='cover';card.append(image);const label=document.createElement('small');label.className='d-block';label.textContent=index===0?'Main photo':'Photo '+(index+1);card.append(label);if(index){const main=document.createElement('button');main.type='button';main.className='btn btn-sm btn-outline';main.textContent='Make main';main.onclick=()=>{photos.unshift(photos.splice(index,1)[0]);confirm.checked=false;paintPhotos();};card.append(main);}const remove=document.createElement('button');remove.type='button';remove.className='btn btn-sm btn-outline';remove.textContent='Remove';remove.onclick=()=>{photos.splice(index,1);confirm.checked=false;paintPhotos();};card.append(remove);root.append(card);});saveDraft();
 }
 $('#livePhotos')?.addEventListener('change',async event=>{
  if(uploading||sending)return;
  const files=[...event.target.files];event.target.value='';if(!files.length)return;issue('');if(photos.length+files.length>Number(form.dataset.photoLimit)){issue('Too many photos. Remove a photo before uploading more.');return;}if(files.some(f=>f.size>Number(form.dataset.photoBytes))){issue('A photo exceeds the size limit.');return;}
  uploading=true;next.disabled=true;event.target.disabled=true;let completed=0;
  try{
   // Upload separately so six valid photos do not exceed PHP's total POST limit.
   for(const file of files){
    $('[data-photo-progress]').textContent='Uploading photo '+(completed+1)+' of '+files.length+'...';
    const body=new FormData(),csrf=window.CustomerPortal.csrf;body.append('submission_key',form.dataset.submissionKey);body.append(csrf.name,csrf.hash);body.append('photos[]',file);
    // Accept selects JSON; the live server rejects the legacy AJAX header.
    const response=await fetch(form.dataset.uploadUrl,{method:'POST',credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf.hash},body});
    let result=null;try{result=await response.json();}catch{}
    if(result?.csrf)window.CustomerPortalUpdateCsrf(result.csrf);
    const fallback=response.status===413?'The server rejected the photo size. Choose a smaller image.':response.status===403?'Your upload session expired or was blocked. Refresh this page and try again.':response.status===401?'Please sign in again before uploading photos.':response.status===404?'The photo upload URL is unavailable. Please contact support.':'Photo upload failed on the server (HTTP '+response.status+'). Please try again or contact support.';
    if(!response.ok)throw new Error(typeof result?.message==='string'?result.message:fallback);
    if(!Array.isArray(result?.photos)||result.photos.length!==1||typeof result.photos[0]?.id!=='string'||typeof result.photos[0]?.url!=='string')throw new Error('The server did not return an upload confirmation. Refresh this page before trying again.');
    photos.push(...result.photos);completed++;confirm.checked=false;paintPhotos();
   }
   $('[data-photo-progress]').textContent='Photos uploaded privately.';
  }catch(e){issue(e instanceof TypeError?'Could not connect to the photo upload service. Check your connection and try again.':e.message);$('[data-photo-progress]').textContent=completed?completed+' photo(s) uploaded. Remaining photos were not added.':'';}
  finally{uploading=false;next.disabled=false;event.target.disabled=false;}
 });


 if(initial.asking_price)price.value=Number(initial.asking_price).toLocaleString('en-US');remarks.value=initial.remarks||'';if(negotiable)negotiable.checked=initial.negotiable===true;$('[name=public_contact]').value=initial.public_contact||'';publicEmail.value=initial.public_email||'';if(labels[initial.selling_method])$('[name=selling_method][value="'+initial.selling_method+'"]').checked=true;agency.value=initial.agency_erp_link_id||'';
 if(agency.selectedOptions[0]?.disabled)agency.value='';
 if(window.jQuery?.fn.select2){
  [agency].forEach(select=>{
   const enhanced=window.jQuery(select);enhanced.select2({width:'100%',minimumResultsForSearch:0,allowClear:true,placeholder:select.options[0].textContent});
   enhanced.on('change.resaleRepresentative',event=>{if(!event.originalEvent)select.dispatchEvent(new Event('change',{bubbles:true}));});
   enhanced.on('select2:open',()=>{const search=document.querySelector('.select2-container--open .select2-search__field');if(search){search.setAttribute('aria-label','Search authorized agencies');search.placeholder='Type to search...';search.focus();}});
  });
 }
 paintPhotos();show(restoredStep);
})();
