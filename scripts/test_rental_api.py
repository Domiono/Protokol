import tempfile,shutil,json,hashlib,subprocess,urllib.request,time,pathlib,os
ROOT=pathlib.Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as td:
 p=pathlib.Path(td);shutil.copy(ROOT/'server/protocol_sync.php',p/'protocol_sync.php')
 for dependency in ['offer_content.php','rental_offer_details.php','rental_offer_details_extra.php','booking_options.php','booking_options_admin.php']:shutil.copy(ROOT/'server'/dependency,p/dependency)
 shutil.copy(ROOT/'server/rental_inventory.php',p/'rental_inventory.php')
 shutil.copy(ROOT/'server/private_rental_files.php',p/'private_rental_files.php')
 shutil.copy(ROOT/'server/admin_auth.php',p/'admin_auth.php')
 shutil.copy(ROOT/'server/phone_events.php',p/'phone_events.php')
 shutil.copy(ROOT/'server/privacy_retention.php',p/'privacy_retention.php')
 (p/'phone_events_data.php').write_text('<?php exit; ?>\n'+json.dumps({'at':'2026-10-28 09:00:00','action':'call','source_id':'home','source':'Strona główna'})+'\n')
 (p/'protocol_devices.json').write_text(json.dumps({'devices':[{'active':True,'token_hash':hashlib.sha256(b'test-admin').hexdigest(),'role':'admin'},{'active':True,'token_hash':hashlib.sha256(b'test-assistant').hexdigest(),'role':'assistant'}]}))
 server=subprocess.Popen([os.environ.get('PHP_BINARY','php'),'-n','-S','127.0.0.1:18723','-t',td],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 try:
  time.sleep(.3)
  seq=0
  def call(op=None,role='admin'):
   global seq
   seq+=1
   if op:
    op=dict(op)
    op.setdefault('op_id','op'+str(seq))
   req=urllib.request.Request('http://127.0.0.1:18723/protocol_sync.php',data=json.dumps({'operations':[op]}).encode() if op else None,headers={'Cookie':'rm_protocol_device=test-'+role,'Content-Type':'application/json','X-RentMor-Sync':'1'})
   return json.load(urllib.request.urlopen(req))
  assert len(call()['site_stats']['phone_events'])==1
  assert call(role='assistant')['site_stats']==[]
  # A new internal equipment name must not be published as an incomplete offer.
  originalProducts = call()['site_products']
  added = call({'action':'equipment_add','name':'Niepublikowana nowa maszyna'})['results'][0]
  assert added['ok'] and not added['exists']
  registry = p/'rental_equipment_names.php'
  assert registry.is_file(), 'New private internal list missing'
  try:
   json.loads(registry.read_text().splitlines()[1])
  except Exception as diagnostic:
   raise AssertionError('Malformed private registry fixture: '+repr(registry.read_bytes())) from diagnostic
  try:
   after_internal_add=call()
  except urllib.error.HTTPError as error:
   raise AssertionError('GET after internal equipment insert returned '+str(error.code)+': '+error.read().decode()) from error
  assert 'Niepublikowana nowa maszyna' in after_internal_add['equipment']
  assert call()['site_products'] == originalProducts
  assert not (p/'data.json').exists(), 'Internal equipment name contaminated public offers'
  registry = p/'rental_equipment_names.php'
  assert registry.is_file() and 'Niepublikowana nowa maszyna' in registry.read_text()
  assert call({'action':'equipment_add','name':'niepublikowana nowa maszyna'})['results'][0]['exists']
  assert json.loads((p/'protocols.json').read_text())==[]
  # Product changes also must not get replaced by the global protocol writer.
  product = {'action':'product_save','name':'Katalog testowy','category':'budowlane',
             'price':'80','deposit':'200','desc':'Test'}
  assert call(product)['results'][0]['ok']
  public = call()['site_products']
  assert any(item.get('name')=='Katalog testowy' for item in public)
  assert any(item.get('name')=='Katalog testowy' for item in json.loads((p/'data.json').read_text()))
  offer=next(item for item in public if item['name']=='Katalog testowy')
  assert call()['booking_options_editor'] and not call(role='assistant')['booking_options_editor']
  revision=offer['booking_options_revision']
  option={'label':'Odkurzacz przemysłowy', 'mode':'bundle', 'amount':'105,50', 'vacuum':True}
  updated=dict(product,product_id=offer['id'],booking_options_revision=revision,booking_options=[option])
  assert not call(updated,role='assistant')['results'][0]['ok']
  assert call(updated)['results'][0]['ok']
  current=next(item for item in call()['site_products'] if item['id']==offer['id'])
  assert current['booking_options'][0]['amount']==105.5 and current['booking_options'][0]['vacuum']
  assert not call(updated)['results'][0]['ok']
  assert call(dict(product,product_id=offer['id'],price='85'))['results'][0]['ok']
  assert next(item for item in call()['site_products'] if item['id']==offer['id'])['booking_options']==current['booking_options']
  create=dict(product,name='Nowy sprzęt z dodatkiem',booking_options_revision=revision,booking_options=[option])
  assert call(create)['results'][0]['ok']
  assert json.loads((p/'protocols.json').read_text())==[]
  # Replaying a queued product creation after the server reply is lost must not
  # create another public offer, even after an unrelated edit of the first one.
  lost_ack=dict(product,name='Created once after lost acknowledgement',op_id='lost-ack-create-01')
  created=call(lost_ack)['results'][0]
  retried=call(lost_ack)['results'][0]
  assert created['ok'] and retried['ok'] and retried.get('duplicate') is True, (created,retried)
  assert retried['id']==created['id'], 'Retried create returned a different product ID'
  edited=call(dict(product,product_id=created['id'],name='Created once, edited',price='85'))['results'][0]
  assert edited['ok'] and edited['id']==created['id']
  retry_after_edit=call(lost_ack)['results'][0]
  assert retry_after_edit['ok'] and retry_after_edit.get('duplicate') is True
  assert retry_after_edit['id']==created['id']
  catalogue=json.loads((p/'data.json').read_text())
  matches=[item for item in catalogue if item['id']==created['id']]
  assert len(matches)==1 and matches[0]['name']=='Created once, edited' and matches[0]['price']==85
  assert not any(item['name']==lost_ack['name'] for item in catalogue), 'Replay recreated an old offer'
  other=call(dict(lost_ack,op_id='lost-ack-create-02'))['results'][0]
  assert other['ok'] and other['id']!=created['id'], 'Different create operation incorrectly deduplicated'
  # Gallery editing must accept only original filenames and preserve shared files.
  uploads=p/'uploads';uploads.mkdir(exist_ok=True)
  shared=uploads/'shared-image.jpg';shared.write_bytes(b'test-image')
  catalog=json.loads((p/'data.json').read_text())
  catalog.extend([
      {'id':'photo-a','name':'Offer A','images':['shared-image.jpg'],'price':80},
      {'id':'photo-b','name':'Offer B','images':['shared-image.jpg'],'price':80}
  ])
  (p/'data.json').write_text(json.dumps(catalog))
  def edit_photo(id,keep):
   return {'action':'product_save','product_id':id,'name':'Edited offer',
           'category':'budowlane','price':'80','deposit':'100','keep_images':keep}
  assert not call(edit_photo('photo-a',['../../private.json']))['results'][0]['ok']
  assert shared.is_file()
  assert call(edit_photo('photo-a',[]))['results'][0]['ok']
  assert shared.is_file(), 'Do not delete a photo referenced by another offer'
  assert call(edit_photo('photo-b',[]))['results'][0]['ok']
  assert not shared.exists(), 'Unreferenced photo should be deleted after commit'
  # Deleting offers must remove only their unreferenced images after catalogue commit.
  shared=uploads/'delete-shared.jpg';shared.write_bytes(b'shared')
  exclusive=uploads/'delete-exclusive.png';exclusive.write_bytes(b'exclusive')
  outside=p/'outside.jpg';outside.write_bytes(b'outside')
  protected=uploads/'.htaccess';protected.write_bytes(b'protected')
  catalog=json.loads((p/'data.json').read_text())
  catalog.extend([
      {'id':'delete-a','name':'Delete A','images':[shared.name,exclusive.name,'../outside.jpg',protected.name],'price':80},
      {'id':'delete-b','name':'Delete B','images':[shared.name],'price':80}
  ])
  (p/'data.json').write_text(json.dumps(catalog))
  before=(p/'data.json').read_bytes()
  assert not call({'action':'product_delete','product_id':'delete-a'},role='assistant')['results'][0]['ok']
  assert (p/'data.json').read_bytes()==before and exclusive.is_file() and shared.is_file()
  assert call({'action':'product_delete','product_id':'delete-a'})['results'][0]['ok']
  assert not exclusive.exists() and shared.is_file(), 'Delete must preserve shared images only'
  assert outside.is_file() and protected.is_file(), 'Delete touched a non-image or outside uploads'
  assert not any(item['id']=='delete-a' for item in json.loads((p/'data.json').read_text()))
  assert call({'action':'product_delete','product_id':'delete-b'})['results'][0]['ok']
  assert not shared.exists(), 'Last reference deleted but file remained'
  assert not call({'action':'product_delete','product_id':'delete-b'})['results'][0]['ok']
  protected.unlink()
  # Photo uploads must be all-or-nothing: invalid files must not save a partial offer.
  tiny_png='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScL/nwAAAABJRU5ErkJggg=='
  before=(p/'data.json').read_bytes()
  photo_offer=dict(product,name='Oferta ze zdjeciem')
  rejected=call(dict(photo_offer,photos_base64=['not-base64']))['results'][0]
  assert not rejected['ok'] and rejected.get('error') and rejected.get('permanent') is True,rejected
  assert (p/'data.json').read_bytes()==before
  assert list(uploads.iterdir())==[], 'Invalid upload left a file behind'
  rejected=call(dict(photo_offer,photos_base64=[tiny_png,'not-base64']))['results'][0]
  assert not rejected['ok'] and rejected.get('error') and rejected.get('permanent') is True,rejected
  assert (p/'data.json').read_bytes()==before
  assert list(uploads.iterdir())==[], 'Partial gallery persisted despite error'
  rejected=call(dict(photo_offer,photos_base64=[tiny_png]*7))['results'][0]
  assert not rejected['ok'] and rejected.get('permanent') is True and (p/'data.json').read_bytes()==before
  rejected=call(dict(photo_offer,photos_base64='not-an-array'))['results'][0]
  assert not rejected['ok'] and rejected.get('permanent') is True and (p/'data.json').read_bytes()==before
  # A storage failure is not a permanent input rejection: preserve the queued operation.
  retryable=dict(photo_offer,op_id='photo-storage-retry',photos_base64=[tiny_png])
  uploads.rmdir()
  uploads.write_text('fixture blocking directory creation')
  try:
   rejected=call(retryable)['results'][0]
   assert not rejected['ok'] and not rejected.get('permanent',False),rejected
   assert (p/'data.json').read_bytes()==before
  finally:
   uploads.unlink()
   uploads.mkdir()
  saved=call(retryable)['results'][0]
  assert saved['ok'],saved
  gallery=next(item for item in json.loads((p/'data.json').read_text()) if item['id']==saved['id'])
  assert len(gallery['images'])==1 and (uploads/gallery['images'][0]).is_file()
  before=(p/'data.json').read_bytes()
  rejected=call(dict(photo_offer,product_id=saved['id'],keep_images=[],photos_base64=['invalid']))['results'][0]
  assert not rejected['ok'] and rejected.get('permanent') is True and (p/'data.json').read_bytes()==before
  assert (uploads/gallery['images'][0]).is_file(), 'Rejected edit deleted existing photo'
  # A failed delete later in the same HTTP batch must not roll back an earlier
  # successful upload. The per-operation file lists must never leak across operations.
  batch=[
      dict(photo_offer,op_id='batch-new-photo',photos_base64=[tiny_png]),
      {'action':'product_delete','op_id':'batch-missing-delete','product_id':'nonexistent-product'}
  ]
  req=urllib.request.Request('http://127.0.0.1:18723/protocol_sync.php',data=json.dumps({'operations':batch}).encode(),headers={'Cookie':'rm_protocol_device=test-admin','Content-Type':'application/json','X-RentMor-Sync':'1'})
  results=json.load(urllib.request.urlopen(req))['results']
  assert results[0]['ok'] and not results[1]['ok'], results
  batch_gallery=next(item for item in json.loads((p/'data.json').read_text()) if item['id']==results[0]['id'])
  assert len(batch_gallery['images'])==1 and (uploads/batch_gallery['images'][0]).is_file(), 'Failed delete removed a previously committed image'
  assert call({'action':'product_delete','product_id':results[0]['id']})['results'][0]['ok']
  assert not (uploads/batch_gallery['images'][0]).exists()
  assert json.loads((p/'protocols.json').read_text())==[]
  assert not call({'action':'equipment_add','name':'Assistant-only'},role='assistant')['results'][0]['ok']
  try:urllib.request.urlopen('http://127.0.0.1:18723/rental_equipment_names.php')
  except urllib.error.HTTPError as error: assert error.code==404
  else: raise AssertionError('Internal equipment registry publicly exposed')
  asset={'action':'asset_save','id':'a','label':'Puzzi 01','equipment':'Puzzi','in_service':False}
  assert call(asset)['results'][0]['ok']
  # Old bookings may be linked to the same physical unit under a former offer title.
  assert call({'action':'asset_save','id':'legacy-asset','label':'Agregat WT20 #2',
      'equipment':'Wabrotech WT20','in_service':False})['results'][0]['ok']
  legacy={'id':'legacy-rent','month':'2030-10','text':'legacy',
      'equipment':'Agregat Malarski Wabrotech wt20i','asset_id':'legacy-asset',
      'start_date':'2030-10-26','end_date':'2030-10-27','time':'10:00','done':True}
  (p/'reservations.json').write_text(json.dumps([legacy]),encoding='utf-8')
  edited=dict(legacy,action='reservation_save',time='13:10')
  assert call(edited)['results'][0]['ok']
  assert next(x for x in call()['reservations'] if x['id']=='legacy-rent')['time']=='13:10'
  assert not call(dict(edited,equipment='Wabrotech WT20i'))['results'][0]['ok']
  assert not call(dict(edited,id='fake-new'))['results'][0]['ok']
  # A different valid booking cannot take the same copy over its occupied dates.
  assert not call(dict(edited,id='other',equipment='Wabrotech WT20'))['results'][0]['ok']
  r={'action':'reservation_save','id':'r1','month':'2030-10','text':'test rental','equipment':'Puzzi','asset_id':'a','start_date':'2030-10-25','end_date':'2030-10-27','daily_rate':'80','deposit':'200','paid':'40'}
  assert call(r)['results'][0]['ok']
  assert not call(dict(r,id='r2'))['results'][0]['ok']
  assert call(dict(r,id='r2',start_date='2030-10-28',end_date='2030-10-29'))['results'][0]['ok']
  second_asset={'action':'asset_save','id':'b','label':'Puzzi 02','equipment':'Puzzi','in_service':False}
  assert call(second_asset)['results'][0]['ok']
  auto_r={'action':'reservation_save','auto_assign':True,'id':'auto1','month':'2030-10',
          'text':'autobook','equipment':'Puzzi','start_date':'2030-10-26','end_date':'2030-10-27'}
  assert call(auto_r)['results'][0]['ok']
  assigned=next(x for x in call()['reservations'] if x['id']=='auto1')
  assert assigned['asset_id']=='b' and assigned['asset_label']=='Puzzi 02'
  assert not call(dict(auto_r,id='auto2'))['results'][0]['ok']
  data=call(role='assistant');assert all('daily_rate' not in x and 'deposit' not in x for x in data['reservations'])
  assert not call(asset,role='assistant')['results'][0]['ok']
  assert call(dict(asset,in_service=True))['results'][0]['ok']
  assert not call(dict(r,id='r3',start_date='2030-11-01',end_date='2030-11-02'))['results'][0]['ok']
  breakdown={'days':2,'extra':'30','add_powder':'10','add_paper':'5','add_disc':'12','add_other':'3','deposit_refund':'200'}
  bad=dict(breakdown,add_disc='14')
  assert not call({'action':'reservation_settle','id':'r1','income':'190','loss':'0','settlement':bad,'actual_return':'2030-10-27'})['results'][0]['ok']
  assert not next(x for x in call()['reservations'] if x['id']=='r1').get('settled',False)
  assert call({'action':'reservation_settle','id':'r1','income':'190','loss':'0','settlement':breakdown,'actual_return':'2030-10-27'})['results'][0]['ok']
  saved=next(x for x in call()['reservations'] if x['id']=='r1')
  assert saved['returned'] and saved['settlement']['add_powder']==10 and saved['settlement']['add_disc']==12
  assert call({'action':'reservation_settle','id':'r2','income':'80','loss':'0','settlement':{'days':1,'extra':'10'},'actual_return':'2030-10-29'})['results'][0]['ok']
  assert next(x for x in call()['reservations'] if x['id']=='r2')['settlement']['extra']=='10'
  # Named extras can be created without adding another product category or double-counting.
  named={'days':2,'extra':'45','add_powder':'10','add_paper':'0',
         'add_disc':'0','add_other':'0',
         'add_custom':[{'name':'Worek do odkurzacza','amount':'20'},
                       {'name':'Nowy filtr','amount':'15'}]}
  bad_named=dict(named,extra='40')
  settlement={'action':'reservation_settle','id':'auto1','income':'125','loss':'0',
              'settlement':bad_named,'actual_return':'2030-10-27'}
  assert not call(settlement)['results'][0]['ok']  # Wrong total.
  assert not next(x for x in call()['reservations'] if x['id']=='auto1').get('settled',False)
  bad_empty=dict(named,add_custom=[{'name':'  ','amount':'20'}])
  assert not call(dict(settlement,settlement=bad_empty))['results'][0]['ok']
  bad_negative=dict(named,add_custom=[{'name':'Filtr','amount':'-1'}])
  assert not call(dict(settlement,settlement=bad_negative))['results'][0]['ok']
  bad_long=dict(named,add_custom=[{'name':'a'*101,'amount':'35'}])
  assert not call(dict(settlement,settlement=bad_long))['results'][0]['ok']
  bad_many=dict(named,add_custom=[{'name':'Pozycja '+str(i),'amount':1} for i in range(21)])
  assert not call(dict(settlement,settlement=bad_many))['results'][0]['ok']
  assert call(dict(settlement,settlement=named))['results'][0]['ok']
  stored=next(x for x in call()['reservations'] if x['id']=='auto1')
  assert stored['settled'] and len(stored['settlement']['add_custom'])==2
  assert stored['settlement']['add_custom'][0]['name']=='Worek do odkurzacza'
  assert stored['settlement']['add_custom'][1]['amount']==15
  assert float(stored['settlement']['extra'])==45
  # Three physical giraffes and three industrial vacuums are one common inventory,
  # regardless of whether the offer is a set, standalone Bosch, or standalone Metabo.
  for i in range(1,4):
   assert call({'action':'asset_save','id':'g'+str(i),'equipment':'Szlifierka żyrafa Stanley',
      'label':'Żyrafa '+str(i),'asset_kind':'giraffe'})['results'][0]['ok']
   assert call({'action':'asset_save','id':'v'+str(i),'equipment':'Odkurzacz przemysłowy Bosch',
      'label':'Odkurzacz '+str(i),'asset_kind':'vacuum'})['results'][0]['ok']
  def booking(id,eq,needs=None):
   op={'action':'reservation_save','auto_assign':True,'id':id,'month':'2030-12',
       'text':'test '+id,'equipment':eq,'start_date':'2030-12-01','end_date':'2030-12-03'}
   if needs is not None:op['needs_vacuum']=needs
   return op
  assert call(booking('vac-alone','Odkurzacz przemysłowy Metabo'))['results'][0]['ok']
  solo=next(x for x in call()['reservations'] if x['id']=='vac-alone')
  assert solo['asset_id']=='v1'
  assert call(booking('combo-one','Żyrafa + odkurzacz'))['results'][0]['ok']
  combo=next(x for x in call()['reservations'] if x['id']=='combo-one')
  assert combo['asset_id']=='g1' and combo['vacuum_asset_id']=='v2'
  assert call(booking('combo-two','Żyrafa Stanley',True))['results'][0]['ok']
  combo2=next(x for x in call()['reservations'] if x['id']=='combo-two')
  assert combo2['asset_id']=='g2' and combo2['vacuum_asset_id']=='v3'
  assert not call(booking('combo-three','Żyrafa + odkurzacz'))['results'][0]['ok']
  assert call(booking('giraffe-alone','Żyrafa Stanley',False))['results'][0]['ok']
  alone=next(x for x in call()['reservations'] if x['id']=='giraffe-alone')
  assert alone['asset_id']=='g3' and not alone.get('vacuum_asset_id')
  # Explicit false does not bypass an offer actually named as a kit.
  assert not call(booking('bypass','Żyrafa + odkurzacz',False))['results'][0]['ok']
  assert not call(dict(booking('giraffe-direct','Żyrafa Stanley'),asset_id='g1',auto_assign=False))['results'][0]['ok']
  assert call({'action':'reservation_settle','id':'vac-alone','income':80,'loss':0,
     'settlement':{'days':2},'actual_return':'2030-12-03'})['results'][0]['ok']
  assert call({'action':'reservation_settle','id':'giraffe-alone','income':80,'loss':0,
     'settlement':{'days':2},'actual_return':'2030-12-03'})['results'][0]['ok']
  assert call(booking('combo-three','Żyrafa + odkurzacz'))['results'][0]['ok']
  third=next(x for x in call()['reservations'] if x['id']=='combo-three')
  assert third['vacuum_asset_id']=='v1'
  assert not call(dict(booking('vac-busy','Odkurzacz przemysłowy Bosch'),asset_id='v2',auto_assign=False))['results'][0]['ok']
  # Quick repair toggle persists and prevents new bookings on that physical unit.
  assert call(dict(second_asset,in_service=True))['results'][0]['ok']
  assert next(a for a in call()['assets'] if a['id']=='b')['in_service']
  assert not call(dict(auto_r,id='maintenance-check',start_date='2030-11-01',end_date='2030-11-02'))['results'][0]['ok']
  assert call(dict(second_asset,in_service=False))['results'][0]['ok']
  assert not next(a for a in call()['assets'] if a['id']=='b')['in_service']
  # Unused copies may be deleted; established bookings, including old settlements
  # and a vacuum used as the secondary item of a kit, must remain traceable.
  fresh={'action':'asset_save','id':'unused-copy','equipment':'Puzzi','label':'Puzzi Spare'}
  assert call(fresh)['results'][0]['ok']
  assert not call({'action':'asset_delete','id':'unused-copy'},role='assistant')['results'][0]['ok']
  assert call({'action':'asset_delete','id':'unused-copy'})['results'][0]['ok']
  assert not any(a['id']=='unused-copy' for a in call()['assets'])
  assert call({'action':'asset_delete','id':'unused-copy'})['results'][0]['ok'] # Idempotent on reconnect.
  assert not call({'action':'asset_delete','id':'a'})['results'][0]['ok'] # Already settled r1.
  assert any(a['id']=='a' for a in call()['assets'])
  assert not call({'action':'asset_delete','id':'v2'})['results'][0]['ok'] # Kit secondary.
  repaired={'action':'asset_save','id':'service-copy','equipment':'Puzzi','label':'Puzzi Repaired',
    'repairs':[{'id':'repair-1','date':'2026-10-25','cost':10,'note':'Filtr'}]}
  assert call(repaired)['results'][0]['ok']
  assert not call({'action':'asset_delete','id':'service-copy'})['results'][0]['ok']
  assert any(a['id']=='service-copy' for a in call()['assets'])
  try:urllib.request.urlopen('http://127.0.0.1:18723/rental_assets.php');raise AssertionError('asset storage publicly readable')
  except urllib.error.HTTPError as e:assert e.code==404
  # Damaged JSON must never be treated as a new empty database by the API.
  original=(p/'reservations.json').read_text()
  (p/'reservations.json').write_text('{damaged')
  import urllib.error
  try:
   call({'action':'reservation_save','id':'will-not-write','month':'2030-12','text':'No'})
   raise AssertionError('Damaged reservations were silently accepted')
  except urllib.error.HTTPError as error:
   assert error.code==503
  assert (p/'reservations.json').read_text()=='{damaged'
  (p/'reservations.json').write_text(original)
  assert call()['reservations']
  asset_storage=(p/'rental_assets.php')
  original_assets=asset_storage.read_text()
  asset_storage.write_text('<?php http_response_code(404); exit; ?>\n{damaged')
  try:
   call({'action':'asset_save','id':'must-not-erase','label':'Broken storage','equipment':'Puzzi'})
   raise AssertionError('Damaged physical stock was silently replaced')
  except urllib.error.HTTPError as error:
   assert error.code==503
  assert '{damaged' in asset_storage.read_text()
  asset_storage.write_text(original_assets)
  # All protocol mutations must refuse a damaged existing database.
  protocol_file=p/'protocols.json'
  correct=protocol_file.read_bytes()
  protocol_file.write_bytes(b'{broken')
  try:
   call({'action':'asset_save','id':'service-copy','label':'Puzzi Repaired','equipment':'Puzzi'})
  except urllib.error.HTTPError as error:
   assert error.code==503
   response=json.loads(error.read())
   assert response['ok'] is False
  else:
   raise AssertionError('Corrupt protocol database was silently reset')
  assert protocol_file.read_bytes()==b'{broken'
  protocol_file.write_bytes(correct)
  assert call({'action':'asset_save','id':'service-copy','label':'Puzzi Repaired','equipment':'Puzzi'})['results'][0]['ok']
  assert (p/'rental_assets.php.lock').is_file(), 'Physical asset writes must hold a common lock'
  # Arbitrary equipment is stored atomically in ONE booking with one finance total.
  for aid,model in [('wall1','Bruzdownica'),('vac-multi','Odkurzacz przemysłowy Multi'),('drill1','Wiertnica')]:
   assert call({'action':'asset_save','id':aid,'label':aid,'equipment':model})['results'][0]['ok']
  multi={'action':'reservation_save','id':'multi','month':'2035-01','text':'fixture group',
         'equipment':'Bruzdownica','start_date':'2035-01-10','end_date':'2035-01-12','time':'08:30',
         'auto_assign':True,'primary_daily_rate':'80','additional_items':[
             {'line_id':'vac-line','equipment':'Odkurzacz przemysłowy Multi','daily_rate':'30','auto_select':True},
             {'line_id':'drill-line','equipment':'Wiertnica','daily_rate':'100','auto_select':True}]}
  result=call(multi)['results'][0];assert result['ok'],result
  saved=next(x for x in call()['reservations'] if x['id']=='multi')
  assert len(saved['additional_items'])==2 and float(saved['daily_rate'])==210
  assert len([x for x in call()['reservations'] if x['id']=='multi'])==1
  assert saved['additional_items'][1]['asset_id']=='drill1'
  before=(p/'reservations.json').read_bytes()
  bad=dict(multi,id='multi2')
  assert not call(bad)['results'][0]['ok']
  assert (p/'reservations.json').read_bytes()==before, 'Partial group write after conflict'
  standalone={'action':'reservation_save','id':'solo-drill','month':'2035-01','text':'fixture',
              'equipment':'Wiertnica','asset_id':'drill1','start_date':'2035-01-11','end_date':'2035-01-12','time':'10:00'}
  assert not call(standalone)['results'][0]['ok'], 'Extra equipment must block standalone bookings'
  assert not call({'action':'asset_delete','id':'drill1'})['results'][0]['ok']
  # Worker response strips every nested price; attempted changes retain admin prices.
  worker=next(x for x in call(role='assistant')['reservations'] if x['id']=='multi')
  assert 'daily_rate' not in worker and 'primary_daily_rate' not in worker
  assert all('daily_rate' not in x for x in worker['additional_items'])
  worker['additional_items'][0]['daily_rate']='9999'
  result=call(dict(worker,action='reservation_save'),role='assistant')['results'][0];assert result['ok'],result
  current=next(x for x in call()['reservations'] if x['id']=='multi')
  assert float(current['daily_rate'])==210 and float(current['additional_items'][0]['daily_rate'])==30
  assert not call(dict(saved,action='reservation_save'))['results'][0]['ok'], 'Stale group overwrote new revision'
  assert not call(dict(multi,additional_items='invalid'))['results'][0]['ok']
  changed=dict(current,action='reservation_save',done=True)
  assert call(changed)['results'][0]['ok']
  issued=next(x for x in call()['reservations'] if x['id']=='multi')
  assert not call(dict(issued,action='reservation_save',additional_items=[]))['results'][0]['ok']
  changed=dict(issued,action='reservation_save',returned=True)
  assert call(changed)['results'][0]['ok']
  assert call(standalone)['results'][0]['ok'], 'Return of whole booking did not free extra item'
  # Duplicate physical selections and duplicate line IDs are invalid, without any write.
  dupe=dict(multi,id='duplicates',start_date='2036-01-10',end_date='2036-01-12',month='2036-01')
  dupe['additional_items']=[{'line_id':'one','equipment':'Bruzdownica','asset_id':'wall1','daily_rate':'0'}]
  before=(p/'reservations.json').read_bytes()
  assert not call(dupe)['results'][0]['ok']
  assert (p/'reservations.json').read_bytes()==before
  dupe['additional_items']=[{'line_id':'same','equipment':'Wiertnica'},{'line_id':'same','equipment':'Wiertnica'}]
  assert not call(dupe)['results'][0]['ok']
  print('Rental API: legacy and multi-equipment atomic writes, availability, permissions and revision checks passed')
 finally:server.terminate();server.wait()

