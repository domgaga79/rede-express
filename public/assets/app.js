'use strict';
const fmt = new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'});
function recalc(){const f=document.querySelector('[data-quote]');if(!f)return;let area=0,bruto=0;document.querySelectorAll('.quote-line').forEach(r=>{const v=n=>Number(r.querySelector(`[name="${n}[]"]`).value)||0;const a=Math.round(v('largura')*v('altura')*1000)/1000;const subtotal=Math.round(a*v('preco')*100)/100; const ao=r.querySelector('[data-line-area]'), so=r.querySelector('[data-line-total]');if(ao)ao.textContent=a.toLocaleString('pt-BR',{maximumFractionDigits:3})+' m²';if(so)so.textContent=fmt.format(subtotal);if(r.querySelector('[name="local[]"]').value.trim()){area+=a;bruto+=subtotal;}});const d=Math.min(100,Math.max(0,Number(f.desconto.value)||0));const n=Math.max(1,Number(f.parcelas.value)||1);document.querySelector('#area').textContent=area.toLocaleString('pt-BR',{maximumFractionDigits:3})+' m²';document.querySelector('#total').textContent=fmt.format(bruto*(1-d/100));document.querySelector('#cardtotal').textContent=n+'x '+fmt.format(bruto/n);}
document.addEventListener('click',e=>{const b=e.target.closest('button');if(!b)return;if(b.hasAttribute('data-print'))window.print();if(b.hasAttribute('data-add')){const root=document.querySelector('#items');if(root.children.length>=300)return;const row=root.firstElementChild.cloneNode(true);row.querySelectorAll('input').forEach(x=>x.value=x.name==='preco[]'?b.dataset.price:'');root.append(row);recalc();}if(b.hasAttribute('data-remove')){const r=b.closest('.quote-line');if(r.parentElement.children.length>1)r.remove();recalc();}});
document.addEventListener('input',e=>{if(e.target.closest('[data-quote]'))recalc();if(e.target.hasAttribute('data-filter')){let s=e.target.value.toLowerCase();e.target.closest('.panel').querySelectorAll('tr').forEach(r=>{if(r.querySelector('td'))r.hidden=!r.textContent.toLowerCase().includes(s);});}});
document.querySelector('#logo-file')?.addEventListener('change',e=>{const f=e.target.files[0];if(!f)return;if(f.size>250000||!['image/png','image/jpeg','image/webp'].includes(f.type)){alert('Selecione imagem de até 250 KB.');e.target.value='';return;}const reader=new FileReader();reader.onload=()=>{document.querySelector('#logo-value').value=reader.result;document.querySelector('#logo-preview').src=reader.result;};reader.readAsDataURL(f);});recalc();

// Evita perder alterações ao navegar para a proposta anteriormente salva.
const quoteForm=document.querySelector('[data-quote]');
if(quoteForm){let dirty=false;quoteForm.addEventListener('input',()=>dirty=true);quoteForm.addEventListener('change',()=>dirty=true);quoteForm.addEventListener('click',e=>{if(e.target.closest('[data-add],[data-remove]'))dirty=true;});quoteForm.addEventListener('submit',()=>dirty=false);window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue='';}});}

// Menu móvel: sem JavaScript, os links continuam disponíveis.
const mobileMenu = document.querySelector('.sidebar .mobile-toggle');
if (mobileMenu) {
  const sidebar = mobileMenu.closest('.sidebar');
  sidebar.classList.add('menu-ready');
  mobileMenu.addEventListener('click', () => {
    const open = sidebar.classList.toggle('menu-open');
    mobileMenu.setAttribute('aria-expanded', String(open));
  });
}

// Unificações: não usar manipuladores inline (CSP script-src self).
document.addEventListener('submit',e=>{const f=e.target;if(!f.matches('form[data-merge-submit]'))return;if(f.dataset.sent){e.preventDefault();return;}f.dataset.sent='1';f.querySelectorAll('button[type=submit],button:not([type])').forEach(b=>b.disabled=true);});
window.addEventListener('pageshow',()=>{document.querySelectorAll('form[data-merge-submit]').forEach(f=>{delete f.dataset.sent;f.querySelectorAll('button[type=submit],button:not([type])').forEach(b=>b.disabled=false);});});

 
// Login: alterna apenas a visibilidade local da senha, sem ler seu valor.
const passwordToggle = document.querySelector('[data-password-toggle]');
if (passwordToggle) {
  const passwordInput = document.getElementById('login-password');
  if (passwordInput) {
    const setPasswordVisible = visible => {
      passwordInput.type = visible ? 'text' : 'password';
      const label = visible ? 'Ocultar senha' : 'Mostrar senha';
      passwordToggle.setAttribute('aria-label', label);
      passwordToggle.title = label;
      passwordToggle.querySelector('[data-eye-open]').hidden = visible;
      passwordToggle.querySelector('[data-eye-closed]').hidden = !visible;
    };
    setPasswordVisible(false);
    passwordToggle.hidden = false;
    passwordToggle.addEventListener('click', () => setPasswordVisible(passwordInput.type === 'password'));
    passwordInput.form?.addEventListener('submit', () => setPasswordVisible(false));
    window.addEventListener('pageshow', () => setPasswordVisible(false));
  }
}
