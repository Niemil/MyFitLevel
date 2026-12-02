(function(){
  var p=document.getElementById('daypop');if(!p)return;
  var seen=false;try{seen=sessionStorage.getItem('daypop')==='1';}catch(e){}
  function close(){p.hidden=true;try{sessionStorage.setItem('daypop','1');}catch(e){}}
  if(!seen)p.hidden=false;
  p.addEventListener('click',function(e){if(e.target===p||e.target.closest('[data-daypop-close]'))close();});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!p.hidden)close();});
})();
