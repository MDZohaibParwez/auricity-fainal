#!/usr/bin/env python3
"""Auricity video editor: takes raw clips from the website, makes one finished reel.

  AURICITY_SITE=https://auricity.com AURICITY_WORKER_KEY=... python3 worker.py [--loop 300]
  python3 worker.py --peek            prints how many videos wait
  python3 worker.py --local job.json  edits a local job (for tests), writes out.mp4

Two kinds of film, chosen by itself:
  tour  no one speaks: the sharpest, steadiest moments, cut on the beat, facts on screen
  talk  someone speaks: pauses are cut out, spoken words as captions, other clips as cutaways
No paid AI is used: ffmpeg, OpenCV and a local speech model only.
"""
import argparse, json, math, os, random, re, shutil, subprocess, sys, tempfile, time, urllib.error, urllib.parse, urllib.request
from pathlib import Path
import cv2, numpy as np

HERE = Path(__file__).resolve().parent
W, H, FPS = 1080, 1920, 30
UA = 'AuricityVideoWorker/1.0'


def run(*a, **k):
    r = subprocess.run([str(x) for x in a], capture_output=True, **k)
    if r.returncode: raise RuntimeError(f"{a[0]}: {r.stderr.decode(errors='replace')[-600:]}")
    return r.stdout


# ---------- website ----------
class Site:
    def __init__(s):
        s.base, s.key = os.environ['AURICITY_SITE'].rstrip('/'), os.environ['AURICITY_WORKER_KEY'].strip()

    def call(s, path, data=b'', ctype='application/json', tries=5):
        for k in range(tries):
            try:
                q = urllib.request.Request(f'{s.base}/api/social/worker/{path}', data=data, method='POST',
                                           headers={'Authorization': 'Bearer ' + s.key, 'Content-Type': ctype, 'User-Agent': UA})
                with urllib.request.urlopen(q, timeout=120) as r: return json.load(r)
            except urllib.error.HTTPError as e:
                body = e.read().decode(errors='replace')[:300]
                if e.code == 409 and '"have"' in body: return json.loads(body)
                if e.code < 500 and e.code != 429: raise RuntimeError(f'{path.split("?")[0]}: HTTP {e.code} {body}')
            except (urllib.error.URLError, TimeoutError, ConnectionError): pass
            time.sleep(3 * (k + 1))
        raise RuntimeError(f'website not reachable ({path.split("?")[0]})')

    def send(s, job, kind, file):
        data, size, up = open(file, 'rb'), os.path.getsize(file), os.urandom(12).hex()
        C = 6 * 1024 * 1024; n = max(1, math.ceil(size / C))
        for i in range(n):
            r = s.call(f'file?job={job}&kind={kind}&upload={up}&i={i}&n={n}&at={i * C}', data.read(C), 'application/octet-stream')
            if 'have' in r and r['have'] != min((i + 1) * C, size): raise RuntimeError('upload out of order')

    def get(s, url, dest):
        q = urllib.request.Request(urllib.parse.quote(url, safe=':/?&=%'), headers={'User-Agent': UA})
        with urllib.request.urlopen(q, timeout=300) as r, open(dest, 'wb') as f: shutil.copyfileobj(r, f)


# ---------- looking at the material ----------
def probe(p):
    d = json.loads(run('ffprobe', '-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', p))
    v = next((s for s in d['streams'] if s['codec_type'] == 'video'), None)
    if not v: raise RuntimeError('no picture in file')
    rot = next((abs(int(x.get('rotation', 0))) for x in v.get('side_data_list', []) if 'rotation' in x), 0)
    w, h = (v['height'], v['width']) if rot in (90, 270) else (v['width'], v['height'])
    return dict(w=w, h=h, dur=float(d['format'].get('duration') or v.get('duration') or 0),
                audio=any(s['codec_type'] == 'audio' for s in d['streams']), hdr=v.get('color_transfer') in ('arib-std-b67', 'smpte2084'))


def look(c):
    """4 small frames a second: sharpness, light, movement, shake."""
    w, h = (160, 284) if c['h'] > c['w'] else (284, 160)
    raw = np.frombuffer(run('ffmpeg', '-v', 'error', '-i', c['path'], '-an', '-vf', f'fps=4,scale={w}:{h},format=gray', '-f', 'rawvideo', '-'), np.uint8)
    f = raw[:len(raw) // (w * h) * w * h].reshape(-1, h, w)
    sharp, light, move = [], [], []
    prev = None
    for g in f:
        sharp.append(cv2.Laplacian(g, cv2.CV_32F).var()); light.append(g.mean())
        fg = np.float32(g)
        move.append(np.hypot(*cv2.phaseCorrelate(prev, fg)[0]) if prev is not None else 0.0); prev = fg
    return dict(sharp=np.array(sharp), light=np.array(light), move=np.array(move))


def windows(clips, length):
    """Good moments of every clip, the best first inside each clip, never overlapping."""
    allsharp = np.concatenate([c['look']['sharp'] for c in clips if c['kind'] == 'video' and len(c['look']['sharp'])] or [np.ones(1)])
    ref = np.median(allsharp) + 1e-6
    out = []
    for ci, c in enumerate(clips):
        if c['kind'] == 'photo': out.append(dict(c=ci, t=0.0, len=99, score=1.0)); continue
        L, n = c['look'], len(c['look']['sharp'])
        need = int(length * 4)
        if c['dur'] < 1.2: continue
        if n <= need: out.append(dict(c=ci, t=0.0, len=c['dur'], score=.6)); continue
        cand = []
        lo, hi = (2, n - need - 2) if n > need + 6 else (0, n - need)    # first/last half second: the phone is being moved
        for i in range(lo, hi + 1):
            s, l, m = (L[k][i:i + need] for k in ('sharp', 'light', 'move'))
            mv = m.mean(); jerk = np.abs(np.diff(m)).mean()
            sc = min(s.min() / ref, 1.5) * .7 + min(s.mean() / ref, 1.5) * .5
            sc -= max(0, 60 - l.mean()) / 40 + max(0, l.mean() - 205) / 30     # too dark, burnt out
            sc += .35 if .4 < mv < 7 else 0                                      # a calm walk beats a frozen shot
            sc -= jerk * .10 + max(0, mv - 9) * .08
            cand.append((sc, i))
        used = []
        for sc, i in sorted(cand, reverse=True):
            if all(abs(i - u) >= need for u in used):
                used.append(i); out.append(dict(c=ci, t=i / 4, len=c['dur'] - i / 4, score=float(sc)))
            if len(used) >= 6: break
    return out


# ---------- speech ----------
def words_of(clips):
    """[(clip, [(start, end, word)])] for clips where a person clearly speaks to the camera."""
    try: from faster_whisper import WhisperModel
    except ImportError: return []
    cand = [i for i, c in enumerate(clips) if c['kind'] == 'video' and c['audio'] and c['dur'] > 4]
    if not cand: return []
    model, out = None, []
    for i in cand:
        c = clips[i]
        from faster_whisper.vad import get_speech_timestamps, VadOptions
        a = np.frombuffer(run('ffmpeg', '-v', 'error', '-i', c['path'], '-vn', '-ac', '1', '-ar', '16000', '-f', 'f32le', '-'), np.float32)
        said = sum(t['end'] - t['start'] for t in get_speech_timestamps(a, VadOptions(min_silence_duration_ms=400))) / 16000
        if said < 5 or said < .3 * min(c['dur'], 40): continue
        model = model or WhisperModel(os.environ.get('WHISPER_MODEL', 'medium'), device='cpu', compute_type='int8')
        seg, _ = model.transcribe(a, word_timestamps=True, vad_filter=True, beam_size=3)
        w = [(x.start, x.end, x.word, x.probability) for s in seg if s.no_speech_prob < .6 for x in s.words]
        if len(w) >= 12: out.append((i, w))
    return out


# ---------- beat ----------
def beats(path, start, dur):
    a = np.frombuffer(run('ffmpeg', '-v', 'error', '-ss', start, '-t', dur, '-i', path, '-ac', '1', '-ar', '11025', '-f', 'f32le', '-'), np.float32)
    hop = 110; n = len(a) // hop
    if n < 200: return np.arange(0, dur, .5)
    S = np.abs(np.fft.rfft(np.lib.stride_tricks.sliding_window_view(np.pad(a, 256), 512)[::hop][:n] * np.hanning(512), axis=1))
    o = np.maximum(np.diff(np.log1p(S * 8), axis=0), 0).sum(1); o -= np.convolve(o, np.ones(80) / 80, 'same'); o = np.maximum(o, 0)
    lag = np.arange(int(60 / 150 * 100.2), int(60 / 72 * 100.2) + 1)
    ac = np.array([(o[l:] * o[:-l]).mean() for l in lag]); L = lag[ac.argmax()]
    ph = max(range(L), key=lambda p: o[p::L].sum())
    return np.arange(ph, n, L) / 100.2


# ---------- picture ----------
def shot(c, t, dur, dest, k=0):
    """One cut, 1080x1920, no sound. A wide clip slowly pans inside the frame instead of losing its sides."""
    grade = 'eq=contrast=1.05:saturation=1.10:gamma=1.03'
    frames = max(1, round(dur * FPS))
    if c['kind'] == 'photo':
        img = cv2.imread(c['path'], cv2.IMREAD_COLOR)
        if img is None: raise RuntimeError('photo not readable')
        ih, iw = img.shape[:2]
        z = 1.10
        s = max(W * z / iw, H * z / ih)
        big = cv2.resize(img, (math.ceil(iw * s), math.ceil(ih * s)), interpolation=cv2.INTER_AREA if s < 1 else cv2.INTER_CUBIC)
        bh, bw = big.shape[:2]
        p = subprocess.Popen(['ffmpeg', '-v', 'error', '-y', '-f', 'rawvideo', '-pix_fmt', 'bgr24', '-s', f'{W}x{H}', '-r', str(FPS), '-i', '-', '-vf', grade + ',format=yuv420p', *ENC, str(dest)], stdin=subprocess.PIPE)
        spare = min(bw - W, bw * .45)
        for i in range(frames):
            u = i / max(1, frames - 1); u = u if k % 2 == 0 else 1 - u
            x = (bw - W) / 2 + (u - .5) * spare; y = (bh - H) / 2
            zoom = 1 + .05 * (i / max(1, frames - 1)) if spare < 160 else 1
            M = np.float32([[zoom, 0, -x * zoom - W * (zoom - 1) / 2], [0, zoom, -y * zoom - H * (zoom - 1) / 2]])
            p.stdin.write(cv2.warpAffine(big, M, (W, H), flags=cv2.INTER_LINEAR, borderMode=cv2.BORDER_REPLICATE).tobytes())
        p.stdin.close()
        if p.wait(): raise RuntimeError('photo render failed')
        return
    tone = 'zscale=t=linear:npl=100,format=gbrpf32le,zscale=p=bt709,tonemap=hable,zscale=t=bt709:m=bt709:r=tv,' if c['hdr'] else ''
    wide = c['w'] / c['h'] > W / H * 1.25
    a, b = (.28, .72) if k % 2 == 0 else (.72, .28)
    x = f"(iw-ow)*({a}+({b - a})*min(t/{dur:.3f}\\,1))" if wide else '(iw-ow)/2'
    vf = f"{tone}fps={FPS},scale={W}:{H}:force_original_aspect_ratio=increase:flags=lanczos,crop={W}:{H}:{x}:(ih-oh)/2,{grade},format=yuv420p,tpad=stop_mode=clone:stop_duration=2"
    run('ffmpeg', '-v', 'error', '-y', '-ss', f'{t:.3f}', '-i', c['path'], '-an', '-vf', vf, '-frames:v', frames, *ENC, dest)


ENC = ['-r', str(FPS), '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '17', '-pix_fmt', 'yuv420p', '-colorspace', 'bt709', '-color_primaries', 'bt709', '-color_trc', 'bt709', '-video_track_timescale', '15360']


# ---------- words on screen ----------
def ts(t): t = max(0, t); return f'{int(t // 3600)}:{int(t // 60 % 60):02d}:{t % 60:05.2f}'
def esc(s): return re.sub(r'[{}\\]', '', str(s)).replace('\n', ' ').strip()


def wrap(s, n):
    out, line = [], ''
    for w in s.split():
        if line and len(line) + 1 + len(w) > n: out.append(line); line = w
        else: line = (line + ' ' + w).strip()
    return out + [line]


def subs(job, cuts, total, caps, dest):
    """Hook, one fact at a time, end card. Text stands free: no box, no outline."""
    st = lambda name, size, color, al, mv: f'Style: {name},Poppins,{size},{color},{color},&H00000000,&H00000000,-1,0,0,0,100,100,0,0,1,0,0,{al},80,80,{mv},1'
    head = ['[Script Info]', 'ScriptType: v4.00+', f'PlayResX: {W}', f'PlayResY: {H}', 'WrapStyle: 2', 'ScaledBorderAndShadow: yes', '', '[V4+ Styles]',
            'Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding',
            st('Hook', 132, '&H00FFFFFF', 2, 430), st('Fact', 170, '&H00FFFFFF', 2, 450), st('Cap', 108, '&H00FFFFFF', 2, 450), st('Big', 190, '&H00FFFFFF', 5, 0), st('Small', 92, '&H00FFFFFF', 5, 0),
            '', '[Events]', 'Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text']
    ev = []
    add = lambda a, b, s, t: ev.append(f'Dialogue: 0,{ts(a)},{ts(b)},{s},,0,0,0,,{t}')
    pop = r'{\fad(90,90)\fscx92\fscy92\t(0,140,\fscx100\fscy100)}'
    end = total - END
    hook_end = min(3.2, end)
    hook = esc(job.get('hook', ''))
    if hook:
        size = 136 if len(hook) <= 34 else 118 if len(hook) <= 52 else 98
        add(0, hook_end, 'Hook', r'{\fad(0,120)\fs%d}' % size + r'\N'.join(wrap(hook, 16 if size > 130 else 19 if size > 110 else 23)))
    if caps:
        for a, b, t in caps:
            if b > hook_end and a < end: add(max(a, hook_end), min(b, end), 'Cap', r'\N'.join(wrap(esc(t), 20)))
    else:
        lines = [esc(x) for x in job.get('lines', []) if esc(x)]
        starts = [c for c in cuts if hook_end - .05 <= c < end - 1.2]
        if lines and starts:
            step = max(1, len(starts) // len(lines))
            pick = starts[::step][:len(lines)]
            for i, a in enumerate(pick):
                b = min(pick[i + 1] if i + 1 < len(pick) else end, a + 3.2)
                t = lines[i]; size = 170 if len(t) <= 12 else 132 if len(t) <= 16 else 104
                add(a, b, 'Fact', pop + r'{\fs%d}' % size + r'\N'.join(wrap(t, 13 if size > 150 else 17 if size > 120 else 21)))
    y = 820
    add(end + .1, total, 'Big', r'{\fad(200,0)\pos(540,%d)}Auricity' % y)
    add(end + .3, total, 'Small', r'{\fad(200,0)\pos(540,%d)}%s' % (y + 170, esc(job.get('site', ''))))
    if job.get('phone'): add(end + .5, total, 'Small', r'{\fad(200,0)\pos(540,%d)}%s' % (y + 290, esc(job['phone'])))
    dest.write_text('\n'.join(head + ev), encoding='utf-8')


# ---------- sound ----------
def whoosh(sr=48000, d=.38, seed=1):
    n = int(sr * d); r = np.random.default_rng(seed); x = r.standard_normal(n); t = np.linspace(0, 1, n)
    y = np.zeros(n); s = b = 0.0
    for i in range(n):                                   # noise through a filter that sweeps up and down
        f = 2 * math.sin(math.pi * (300 + 2600 * math.sin(math.pi * t[i])) / sr); s += f * b; h = x[i] - s - .9 * b; b += f * h; y[i] = b
    y *= np.sin(np.pi * t) ** 2
    return y / np.abs(y).max()


END = 2.8


def edit(job, tmp, say=print):
    tmp = Path(tmp).resolve()
    clips = []
    for c in job['clips']:
        try:
            if c['kind'] == 'video': c.update(probe(c['path'])); c['look'] = look(c)
            elif cv2.imread(c['path']) is None: raise RuntimeError('photo not readable')
            clips.append(c)
        except Exception as e: say('skipped one file:', e)
    if not clips: raise RuntimeError('Koi clip khul nahi payi. MP4/MOV video ya JPG/PNG photo bhejiye.')
    target = float(job.get('seconds', 34)); body = target - END
    talk = words_of(clips)
    rnd = random.Random(job['id'])
    tracks = json.loads((HERE / 'music/tracks.json').read_text())
    track = rnd.choice([t for t in tracks if t['mood'] == ('calm' if talk else 'bright')] or tracks)
    mpath = HERE / 'music' / track['file']

    cuts, plan, caps, voice = [], [], [], []
    if talk:
        t = 0.0
        for ci, ws in talk:                               # keep whole sentences, drop pauses over 0.45 s
            seg = [[ws[0][0], ws[0][1], [ws[0]]]]
            for w in ws[1:]:
                if w[0] - seg[-1][1] > .45: seg.append([w[0], w[1], [w]])
                else: seg[-1][1] = w[1]; seg[-1][2].append(w)
            for a, b, g in seg:
                if t >= body - 1: break
                a = max(0, a - .06); b = min(clips[ci]['dur'], b + .12)
                if t + b - a > body:                       # end on a word, not inside one
                    fit = [w for w in g if w[1] + .12 - a <= body - t]
                    if not fit: break
                    b = fit[-1][1] + .12; g = fit
                d = round((b - a) * FPS) / FPS
                plan.append((ci, a, d)); voice.append((ci, a, d, t)); cuts.append(t)
                sure = np.mean([w[3] for w in g]) > .55      # unsure words are not shown at all
                for k in range(0, len(g) if sure else 0, 3):
                    q = g[k:k + 3]; caps.append((t + q[0][0] - a, t + (g[k + 3][0] - a if k + 3 < len(g) else d), ''.join(w[2] for w in q).strip()))
                t += d
        bodylen = t
    else:
        bt = beats(mpath, track['start'], target + 2)
        gap = float(np.median(np.diff(bt))) if len(bt) > 2 else .5
        per = max(2, round(2.4 / gap)); marks = [0.0]
        while marks[-1] < body - gap * per * .6:
            nxt = bt[bt > marks[-1] + gap * (per - .5)]
            marks.append(float(nxt[0]) if len(nxt) else marks[-1] + gap * per)
        lens = np.diff(marks)
        win = sorted(windows(clips, 2.7), key=lambda x: -x['score'])
        if not win: raise RuntimeError('Clips bahut chhoti hain. Har jagah 5-8 second ki clip banaiye.')
        good = [w for w in win if w['score'] > win[0]['score'] - 1.3]
        take, seen = [], set()
        for w in good:                                     # every place once before any place twice
            if w['c'] not in seen: take.append(w); seen.add(w['c'])
        take = (take + [w for w in good if w not in take])[:len(lens)]
        if len(take) < len(lens):                          # little material: a shorter film, not the same shot again
            lens = lens[:max(1, len(take))]
        first, rest = take[0], sorted(take[1:], key=lambda w: (w['c'], w['t']))
        t = 0.0
        for w, d in zip([first] + rest, lens):
            d = round(min(d, w['len']) * FPS) / FPS
            plan.append((w['c'], w['t'], d)); cuts.append(t); t += d
        bodylen = t
    if bodylen < 5: raise RuntimeError('Itni kam clips se video nahi banega. 4-5 alag jagah ki clips bhejiye.')
    total = bodylen + END

    say(f'{"talk" if talk else "tour"}: {len(plan)} cuts, {total:.1f} s')
    files = []
    for k, (ci, a, d) in enumerate(plan):
        shot(clips[ci], a, d, tmp / f's{k:03d}.mp4', k); files.append(tmp / f's{k:03d}.mp4')
    last = plan[-1]                                        # end card: the last picture goes on, soft and dark
    lc = clips[last[0]]
    shot(lc, min(last[1] + last[2], max(0, lc.get('dur', 0) - END)) if lc['kind'] == 'video' else 0, END, tmp / 'e0.mp4', len(plan) - 1)
    run('ffmpeg', '-v', 'error', '-y', '-i', tmp / 'e0.mp4', '-vf', 'scale=270:480,gblur=9,scale=1080:1920:flags=bicubic,eq=brightness=-0.22:saturation=0.8', *ENC, tmp / 'end.mp4'); files.append(tmp / 'end.mp4')
    (tmp / 'list.txt').write_text(''.join(f"file '{f}'\n" for f in files))
    run('ffmpeg', '-v', 'error', '-y', '-f', 'concat', '-safe', '0', '-i', tmp / 'list.txt', '-c', 'copy', tmp / 'body.mp4')

    over = []                                              # talk: other clips over the voice, never over the first 4 s
    if talk:
        used = {i for i, _ in talk}; bro = [w for w in sorted(windows(clips, 2.7), key=lambda x: -x['score']) if w['c'] not in used]
        at = 4.2
        for k, w in enumerate(bro):
            d = min(2.6, w['len'])
            if at + d > bodylen - 1.5: break
            shot(clips[w['c']], w['t'], d, tmp / f'b{k:02d}.mp4', k); over.append((tmp / f'b{k:02d}.mp4', at, d)); at += d + 3.2

    subs(job, cuts, total, caps, tmp / 't.ass')
    # lower part a little darker, as light falls off: keeps white words readable without a box
    g = np.zeros((H, W, 4), np.uint8); g[..., 3] = (np.clip((np.arange(H) - 720) / 620, 0, 1) ** 1.2 * 138).astype(np.uint8)[:, None]
    cv2.imwrite(str(tmp / 'g.png'), g)

    sr = 48000; n = int(total * sr) + sr // 10
    fx = np.zeros(n)
    if not talk:
        for k, c in enumerate(cuts[1:], 1):
            if k % 2 == 0: continue
            w = whoosh(sr, seed=k); a = int(max(0, c - .19) * sr); fx[a:a + len(w)] += w[:n - a] * .16
    vo = np.zeros(n)
    for ci, a, d, at in voice:
        x = np.frombuffer(run('ffmpeg', '-v', 'error', '-ss', f'{a:.3f}', '-t', f'{d:.3f}', '-i', clips[ci]['path'], '-vn', '-ac', '1', '-ar', sr, '-af', 'highpass=f=80,afftdn=nr=10', '-f', 'f32le', '-'), np.float32).copy()
        k = min(480, len(x) // 2); x[:k] *= np.linspace(0, 1, k); x[-k:] *= np.linspace(1, 0, k)
        i = int(at * sr); vo[i:i + len(x)] += x[:n - i]
    for name, x in (('fx', fx), ('vo', vo)): (tmp / f'{name}.f32').write_bytes(x.astype(np.float32).tobytes())
    raw = lambda f: ['-f', 'f32le', '-ar', sr, '-ac', '1', '-i', tmp / f]
    vin = ['-i', tmp / 'body.mp4', '-i', tmp / 'g.png', '-ss', track['start'], '-t', f'{total:.3f}', '-i', mpath, *raw('vo.f32'), *raw('fx.f32')]
    fc, cur = '', '[0:v]'
    for k, (f, at, d) in enumerate(over):
        vin += ['-itsoffset', f'{at:.3f}', '-i', f]
        fc += f"{cur}[{5 + k}:v]overlay=eof_action=pass:enable='between(t,{at:.3f},{at + d - .02:.3f})'[o{k}];"; cur = f'[o{k}]'
    fonts = HERE / 'fonts'
    fc += f"{cur}[1:v]overlay=0:0,ass={tmp / 't.ass'}:fontsdir={fonts},format=yuv420p[v];"
    fc += f"[2:a]loudnorm=I=-16:TP=-2,aresample={sr},afade=t=in:d=0.05,afade=t=out:st={total - 1.4:.2f}:d=1.4,volume={'-3dB' if talk else '0dB'}[m];"
    if talk: fc += '[3:a]loudnorm=I=-15:TP=-2,aresample=48000,asplit[va][vb];[m][vb]sidechaincompress=threshold=0.02:ratio=10:attack=20:release=450:makeup=1,volume=-7dB[md];[va][md][4:a]amix=inputs=3:normalize=0[mx];'
    else: fc += '[3:a]anullsink;[m][4:a]amix=inputs=2:normalize=0[mx];'
    fc += '[mx]loudnorm=I=-14:TP=-1.5,aresample=48000,alimiter=limit=0.84[a]'
    out = tmp / 'out.mp4'
    fin = ['-c:v', 'libx264', '-preset', 'medium', '-crf', '20', '-maxrate', '10M', '-bufsize', '16M', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '192k', '-movflags', '+faststart']
    run('ffmpeg', '-v', 'error', '-y', *vin, '-filter_complex', fc, '-map', '[v]', '-map', '[a]', '-t', f'{total:.3f}', *fin, out)
    # Google Business Profile takes at most 30 seconds.
    goog = out
    if total > 29.5:
        goog = tmp / 'google.mp4'; cut = 29.4 - END
        run('ffmpeg', '-v', 'error', '-y', '-i', out, '-filter_complex',
            f'[0:v]split[a][b];[a]trim=0:{cut:.3f},setpts=PTS-STARTPTS[v1];[b]trim={bodylen:.3f},setpts=PTS-STARTPTS[v2];[v1][v2]concat=n=2:v=1:a=0[v];[0:a]asplit[c][d];[c]atrim=0:{cut:.3f},asetpts=PTS-STARTPTS,afade=t=out:st={cut - .15:.3f}:d=0.15[a1];[d]atrim={bodylen:.3f},asetpts=PTS-STARTPTS[a2];[a1][a2]concat=n=2:v=0:a=1[ao]',
            '-map', '[v]', '-map', '[ao]', *fin, goog)
    run('ffmpeg', '-v', 'error', '-y', '-ss', '0.6', '-i', out, '-frames:v', '1', '-q:v', '3', tmp / 'cover.jpg')
    # last look before it leaves: length, picture and sound must be there
    q = probe(out)
    if not q['audio'] or abs(q['dur'] - total) > .6 or q['w'] != W: raise RuntimeError('finished film failed its own check')
    return dict(out=out, google=goog, cover=tmp / 'cover.jpg', duration=round(q['dur'], 2), mode='talk' if talk else 'tour', music_credit=track['credit'])


def work(site):
    job = site.call('next').get('job')
    if not job: return False
    print('job', job['id'], len(job['clips']), 'files', flush=True)
    with tempfile.TemporaryDirectory() as tmp:
        try:
            for i, c in enumerate(job['clips']):
                c['path'] = f'{tmp}/in{i:02d}' + Path(urllib.parse.urlparse(c['url']).path).suffix.lower()
                site.get(c['url'], c['path'])
            r = edit(job, tmp)
            site.send(job['id'], 'video', r['out']); site.send(job['id'], 'cover', r['cover'])
            site.send(job['id'], 'google', r['google'])
            site.call(f"done?job={job['id']}", json.dumps({k: r[k] for k in ('duration', 'mode', 'music_credit')}).encode())
            print('done', r['duration'], 's', flush=True)
        except Exception as e:
            print('failed:', e, flush=True)
            msg = str(e)
            site.call(f"fail?job={job['id']}", json.dumps({'error': msg if re.match(r'(Koi|Clips|Itni)', msg) else 'Editing mein dikkat: ' + msg[:200]}).encode())
    return True


if __name__ == '__main__':
    ap = argparse.ArgumentParser(); ap.add_argument('--peek', action='store_true'); ap.add_argument('--loop', type=int); ap.add_argument('--local')
    a = ap.parse_args()
    if a.local:
        t = Path(a.local).parent / 'tmp'; shutil.rmtree(t, ignore_errors=True); t.mkdir(); print(edit(json.loads(Path(a.local).read_text()), t)); sys.exit()
    s = Site()
    if a.peek: print(s.call('next?peek=1')['waiting']); sys.exit()
    while True:
        n = 0
        while n < 4 and work(s): n += 1
        if not a.loop: break
        time.sleep(a.loop)
