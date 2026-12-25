"""End-to-end test: python3 tests/e2e.py <repo> "" (or a sub-folder name). Needs php on PATH."""
import io, zipfile, tempfile, re, sys, base64, subprocess, shutil, time, os, urllib.request, urllib.parse, http.cookiejar, uuid, glob
src, sub = sys.argv[1], sys.argv[2]
root=tempfile.mkdtemp()+'/site'; LOG=root+'.log'
app=os.path.join(root,sub) if sub else root
shutil.copytree(src,app,ignore=shutil.ignore_patterns('.git','data','dist'))
os.makedirs(app+'/data'); shutil.copy(src+'/data/.htaccess',app+'/data/'); shutil.copy(src+'/data/index.php',app+'/data/')
p=subprocess.Popen(['php','-d','opcache.enable_cli=0','-d','opcache.enable=0','-d','upload_max_filesize=2M','-d','post_max_size=8M','-S','127.0.0.1:8765','-t',root],stdout=subprocess.DEVNULL,stderr=open(LOG,'w'))
time.sleep(1)
B='http://127.0.0.1:8765/'+(sub+'/' if sub else '')
fails=0
def ok(c,m):
    global fails
    if not c: fails+=1; print('FAIL',m)
    else: print('ok  ',m)
class C:
    def __init__(s): s.o=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def req(s,path,data=None,files=None,field='files[]'):
        url=path if path.startswith('http') else B+path
        h={}; body=None
        if files is not None:
            bd=uuid.uuid4().hex; body=b''
            for k,v in data.items(): body+=f'--{bd}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
            for n,c in files: body+=f'--{bd}\r\nContent-Disposition: form-data; name="{field}"; filename="{n}"\r\n\r\n'.encode()+c+b'\r\n'
            body+=f'--{bd}--\r\n'.encode(); h['Content-Type']='multipart/form-data; boundary='+bd
        elif data is not None: body=urllib.parse.urlencode(data).encode()
        try: r=s.o.open(urllib.request.Request(url,body,h))
        except urllib.error.HTTPError as e: r=e
        s.raw=r.read(); s.code=r.status if hasattr(r,'status') else r.code; s.headers=r.headers; s.url=r.geturl()
        return s.raw.decode('utf-8','replace')
    def tok(s,path): return re.search(r'name="_csrf" value="(\w+)"',s.req(path)).group(1)
try:
    a=C(); t=a.tok('')
    ok('name="password2"' in a.raw.decode(),'installer shown')
    d=dict(_csrf=t,title='وبلاگ صابر',username='saber',password='secret-pass-1',password2='secret-pass-1',timezone='Asia/Tehran',tagline='',email='')
    h=a.req('',d)
    sec=base64.b64decode(re.search(r'base64,([^"]+)',h).group(1)).decode('utf-8-sig')
    admin=re.search(r'\?r=(panel-\w+)',sec).group(1); code=re.findall(r': ([0-9A-F]{8})\r',sec)[0]
    ok('secret-pass-1' in sec and (sub+'/' if sub else '') in sec,'secrets file content')
    import html as H
    hidden=H.unescape(re.search(r'name="secrets" value="([^"]*)"',h).group(1))
    ok(hidden.replace('\r','')==sec.replace('\r',''),'secrets survive retry')
    h=a.req('',dict(_csrf=t,step='confirm',code='00000000',secrets=hidden)); ok('notice error' in h and 'name="code"' in h,'wrong code rejected')
    h=a.req('',dict(_csrf=t,step='confirm',code=code.lower(),secrets=hidden)); ok('r='+admin in a.url and 'edit/new' in h,'activated, admin signed in')
    g=C(); h=g.req(''); ok('سلام دنیا' in h and admin not in h and 'name="password2"' not in h,'home public, no admin link')
    for f in ['data/config.php','data/rate.php','data/lock.php','app/core.php','data/index.php']:
        h=g.req(f); ok('admin_hash' not in h and 'secret' not in h and len(g.raw)==0 or g.code==404,'direct '+f+' leaks nothing')
    for f in glob.glob(app+'/data/**/*.php',recursive=True):
        if not f.endswith('index.php'): assert open(f,'rb').read().startswith(b'<?php http_response_code(404)'),f
    png=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
    t=a.tok(f'?r={admin}/edit/new')
    a.req(f'?r={admin}/edit/new',dict(_csrf=t,title='پست <b>یک</b>',body='# تیتر\n**پررنگ** <script>alert(1)</script>\n[x](javascript:alert(1))\n![a](file:عکس -1-.png)\n![b](file:pic.png)\n[g](https://example.com/?a=1&b=*z*)',published='1',comments='1'),files=[('pic.png',png),('x<?php.txt',b'<?php echo "pwn"; ?>')])
    pid=re.search(r'edit/(\w{16})',a.url).group(1)
    h=g.req(f'?r=post/{pid}')
    ok('<script>' not in h and 'href="javascript' not in h and '<strong>پررنگ' in h and '&lt;b&gt;' in h,'markdown escaped')
    ok('<img loading="lazy"' in h and 'href="https://example.com/?a=1&amp;b=*z*"' in h,'image and link')
    links=[l.replace('&amp;','&') for l in re.findall(r'href="([^"]*r=file/[^"]*)"',h)]
    g.req('http://127.0.0.1:8765'+links[0]); ok(g.raw==png and g.headers['Content-Type']=='image/png','image bytes intact')
    g.req('http://127.0.0.1:8765'+links[1]); ok(g.raw==b'<?php echo "pwn"; ?>' and 'attachment' in g.headers['Content-Disposition'],'text file downloads, not executed')
    t=a.tok(f'?r={admin}/edit/new')
    h=a.req(f'?r={admin}/edit/new',dict(_csrf=t,title='bad',body=''),files=[('a.php',b'<?php')]); ok('notice error' in h and 'edit/new' in a.url,'php upload rejected')
    h=a.req(f'?r={admin}/edit/new',dict(_csrf=t,title='big',body=''),files=[('a.zip',b'0'*(3*1048576))]); ok('notice error' in h,'oversize rejected')
    a.req(f'?r={admin}/edit/new',dict(_csrf=t,title='huge',body=''),files=[('a.zip',b'0'*(9*1048576))]); ok(a.code==413,'post_max_size handled')
    a.req(f'?r={admin}/edit/new',dict(_csrf=t,title='پیش‌نویس',body='x'))
    did=re.search(r'edit/(\w{16})',a.url).group(1)
    g.req(f'?r=post/{did}'); ok(g.code==404,'draft hidden')
    a.req(f'?r={admin}/edit/new',dict(title='nocsrf',body='')); ok(a.code==403,'csrf enforced')
    g.req(f'?r={admin}/settings'); ok('name="password"' in g.raw.decode() and 'custom' not in g.raw.decode().lower(),'settings need login')
    m=C(); t=m.tok('?r=register')
    m.req('?r=register',dict(_csrf=t,name='saber',password='member-pass')); ok('r=register' in m.url,'admin name reserved')
    m.req('?r=register',dict(_csrf=t,name='مینا',password='member-pass',website='')); ok('r=letters' in m.url,'member registered')
    m.req(f'?r={admin}'); ok('edit/new' not in m.raw.decode(),'member is not admin')
    t=m.tok(f'?r=post/{pid}'); m.req(f'?r=post/{pid}',dict(_csrf=t,body='نظر من'))
    ok('نظر من' not in g.req(f'?r=post/{pid}'),'comment waits for approval')
    h=a.req(f'?r={admin}/comments'); cid=re.search(r'name="comment" value="(\w+)"',h).group(1); t=a.tok(f'?r={admin}/comments')
    a.req(f'?r={admin}/comments',dict(_csrf=t,post=pid,comment=cid,action='approve'))
    ok('نظر من' in g.req(f'?r=post/{pid}'),'approved comment public')
    t=m.tok('?r=letters'); m.req('?r=letters',dict(_csrf=t,subject='درود',body='متن نامه'),files=[('cv.pdf',b'%PDF-1.4 test')])
    lid=re.search(r'letter/(\w{16})',m.url).group(1); h=m.raw.decode()
    fl=re.search(r'href="([^"]*r=file/letter/[^"]*)"',h).group(1)
    m.req('http://127.0.0.1:8765'+fl); ok(m.raw==b'%PDF-1.4 test','owner downloads attachment')
    o=C(); t=o.tok('?r=register'); o.req('?r=register',dict(_csrf=t,name='دیگری',password='member-pass',website=''))
    o.req(f'?r=letter/{lid}'); c1=o.code; o.req('http://127.0.0.1:8765'+fl); c2=o.code; g.req('http://127.0.0.1:8765'+fl)
    ok(c1==404 and c2==404 and g.code==404,'others cannot read letter or file')
    t=a.tok(f'?r={admin}/letter/{lid}'); a.req(f'?r={admin}/letter/{lid}',dict(_csrf=t,body='پاسخ مدیر'),files=[])
    ok('پاسخ مدیر' in m.req(f'?r=letter/{lid}'),'admin reply seen')
    h=a.req(f'?r={admin}/members'); uid=re.search(r'name="user" value="(\w+)"',h).group(1); t=a.tok(f'?r={admin}/members')
    a.req(f'?r={admin}/members',dict(_csrf=t,user=uid,action='block'))
    m.req('?r=letters'); ok('r=login' in m.url,'blocked member signed out')
    t=a.tok(f'?r={admin}/settings')
    a.req(f'?r={admin}/settings',dict(_csrf=t,title='T',author='saber',lang='en',timezone='Asia/Tehran',accent='#112233',css='</style><script>',max_mb='4',registration='1'))
    h=g.req(''); ok('dir="ltr"' in h and '</style><script>' not in h,'settings applied safely')
    png2=png
    for q in ['',f'?r={admin}','?r=about','?r=login','?r=nope']:
        assert 'class="project"' in a.req(q) and 'class="project"' in g.req(q),q
    ok(True,'project link on all pages')
    t=a.tok(f'?r={admin}/settings')
    base=dict(_csrf=t,title='T',author='saber',lang='en',timezone='Asia/Tehran',accent='#112233',max_mb='4',footer='my footer')
    a.req(f'?r={admin}/settings',base,files=[('l.png',png)]); h=g.req('?r=about'); ok('r=logo' in h and 'my footer' in h,'logo and footer set')
    g.req('?r=logo'); ok(g.raw==png,'logo served')
    a.req(f'?r={admin}/settings',base,files=[('l.pdf',b'%PDF')]); g.req('?r=logo'); ok(g.raw==png,'non-image logo rejected')
    a.req(f'?r={admin}/settings',dict(base,remove_logo='1'),files=[]); ok('r=logo' not in g.req(''),'logo removed')
    a.req(f'?r={admin}/about',dict(_csrf=t,body='درباره‌ی من')); ok('درباره‌ی من' in g.req('?r=about'),'about page')
    t=a.tok(f'?r={admin}/edit/{pid}'); a.req(f'?r={admin}/edit/{pid}',dict(_csrf=t,action='delete',sure='1'))
    g.req(f'?r=post/{pid}'); ok(g.code==404,'post deleted')
    # updating from an uploaded release package
    def package(version, extra={}, drop=()):
        d=tempfile.mkdtemp(); subprocess.run(['sh',src+'/tests/build.sh',version,d],check=True,stdout=subprocess.DEVNULL)
        inp=zipfile.ZipFile(f'{d}/weblog-{version}.zip'); buf=io.BytesIO(); out=zipfile.ZipFile(buf,'w')
        for n in inp.namelist():
            if n not in drop and n not in extra: out.writestr(n,inp.read(n))
        for n,c in extra.items(): out.writestr(n,c)
        out.close(); return buf.getvalue()
    def upload(blob):
        t=a.tok(f'?r={admin}/settings')
        return a.req(f'?r={admin}/update',dict(_csrf=t,action='upload'),files=[('w.zip',blob)],field='package')
    version=lambda: open(app+'/app/version.php').read()
    before=version()
    for name,blob in [('path traversal',package('9.0.0',{'../evil.php':'<?php'})),('unexpected file',package('9.0.0',{'shell.php':'<?php'})),
                      ('syntax error',package('9.0.0',{'app/admin.php':'<?php function ('})),('missing core',package('9.0.0',drop=('app/core.php',))),
                      ('older',package('0.9.0')),('not a zip',b'nope')]:
        h=upload(blob); ok('notice error' in h and version()==before and not os.path.exists(app+'/shell.php') and not os.path.exists(root+'/evil.php'),'update rejects '+name)
    cfg=open(app+'/data/config.php').read()
    h=upload(package('9.0.0',{'data/config.php':'overwritten','assets/new.css':'x{}'}))
    ok('notice ok' in h and '9.0.0' in version() and os.path.exists(app+'/assets/new.css') and open(app+'/data/config.php').read()==cfg,'update installs, data untouched')
    ok('9.0.0' in a.req(f'?r={admin}/update'),'new version runs')
    t=g.tok(''); g.req(f'?r={admin}/update',dict(_csrf=t,action='upload')); ok('name="password"' in g.raw.decode(),'update needs admin')
    x=C(); t=x.tok(f'?r={admin}')
    for i in range(9): h=x.req(f'?r={admin}',dict(_csrf=t,name='saber',password='nope'))
    ok('Too many' in h,'admin login throttled')
    os.remove(app+'/data/config.php'); ok('name="password2"' in C().req('') ,'reinstall possible after removing config')
    open(app+'/data/config.php','w').write('broken'); C().req(''); n=C(); n.req(''); ok(n.code==500,'damaged config fails closed')
finally: p.terminate()
print('failures:',fails); print(open(LOG).read().count('PHP '), 'php warnings')
sys.exit(1 if fails else 0)
