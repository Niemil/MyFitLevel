(function(){
  // item details
  var dlg=null;
  function close(){if(dlg){dlg.remove();dlg=null;}}
  document.addEventListener('click',function(e){
    var b=e.target.closest('[data-info]');
    if(b){var src=document.getElementById(b.getAttribute('data-info'));if(!src)return;close();
      dlg=document.createElement('div');dlg.className='itemdlg';var box=document.createElement('div');box.innerHTML=src.innerHTML;dlg.appendChild(box);document.body.appendChild(dlg);return;}
    if(e.target.closest('[data-close]')||(dlg&&e.target===dlg)){e.preventDefault();close();}
  });
  document.addEventListener('keydown',function(e){if(e.key==='Escape')close();});
  // search
  var q=document.getElementById('shopq');if(!q)return;
  var n=document.getElementById('shopqn');
  var pre=(location.search.match(/[?&]q=([^&]*)/)||[])[1];
  if(pre){q.value=decodeURIComponent(pre.replace(/\+/g,' '));setTimeout(function(){q.dispatchEvent(new Event('input'));},0);}
  q.addEventListener('input',function(){
    var t=q.value.trim().toLowerCase(),shown=0;
    var cards=document.querySelectorAll('.card');
    cards.forEach(function(c){
      var items=c.querySelectorAll('.gshop .gitem');if(!items.length)return;
      var any=0;items.forEach(function(it){var ok=!t||it.textContent.toLowerCase().indexOf(t)>-1;it.style.display=ok?'':'none';if(ok)any++;});
      shown+=any;c.style.display=(!t||any)?'':'none';
    });
    if(n)n.textContent=t?(shown?shown+' found':'Nothing found'):'';
  });
})();
