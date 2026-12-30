/* 今日の東京湾 潮流表。計算は「潮と流れマップ」の自作モデル（潮汐だけ・水深平均・実測未検証）と同じ係数と式。通信はしない。 */
(function () {
  'use strict';
  var P = [{"n":"観音崎沖","c":[46,-4.3,-0.7,-1,-4,-10.3,-5.3,-5,-12.4,-70.2,-3.6,-1,7.6,-30,-10.6,-4,25.8,-90.7,3,-9.7,-31.3,45,28.6,-66.4,-264.3,334.6,26.7,-18.7,-192.6,95.4,7,-6,-52,30.4,21.7,21.6,8.9,-5.8,24,20.9,-11.5,-2.8,1,2.6,7,11.3,3,-3,-21,-12]},{"n":"台船（馬堀沖）","c":[-13.8,-4.4,1,6.6,0,-3,-16.6,28.6,9.9,-12,-12,11,7.9,-6,-37.7,32.6,23.9,-17.9,18.6,-11.1,-11.6,7,128.4,-78,-76.2,54.3,77.8,-6.4,-46.5,6,21.7,-3.1,-13,3,-4,4.1,-0.1,-6,2,-0.9,-4,-4.4,-3,-2,1,1,1.9,-1,1,0]},{"n":"猿島沖","c":[-1.6,3.8,-1.9,4.6,0,-6,-14.6,17,21.5,-23.9,-8,8,13,-9,-25.6,22.6,40.9,-27,13.6,-6,-18,10.4,87.6,-42.1,-125.1,69,48.1,3.6,-74.8,2.2,13.1,0,-21,2,1.4,1,0.9,-6.6,6,-1,-6,-3,-1,-3,2,2.3,0,1,-1,0.4]},{"n":"中ノ瀬","c":[-2,-6.5,0,-4,-1,-3,9,-19.9,2,-15.6,7,-7.9,4,-7,21.1,-22.5,14,-22,-12.1,8,-10,9,-89.5,60,-69.7,73.2,-53.4,6.9,-46.6,16.2,-14.9,3,-13,6,0.6,-1,-1,-2,-4.9,2,-6,1,2,3,1.6,2,0,0,0,0]},{"n":"木更津沖","c":[-2,-1.4,-0.8,-3,0,-0.1,1.7,-15.9,1,-1.7,4.2,-6.6,0.1,-0.2,13.9,-19.7,0.8,-1.3,-9.2,7.9,-0.7,0.2,-73,59.7,-3.9,1.6,-45.9,10.6,-2,-0.3,-12.6,3.8,-0.3,0.1,2.2,-4.4,0,2,-1,-1.8,-1,2,2,1.2,0,1,0,0,0,-0.1]}], D = [[1,-2,0,1,0,0],[1,-1,0,0,0,0],[1,1,-2,0,0,0],[1,1,0,0,0,0],[2,-1,0,1,0,0],[2,0,0,0,0,0],[2,2,-2,0,0,0],[2,2,0,0,0,0],[4,0,0,0,0,0],[4,2,-2,0,0,0],[4,-1,0,1,0,0],[6,0,0,0,0,0]], PH = [90,90,90,-90,0,0,0,0,0,0,0,0], ND = ["O1","O1","one","K1","M2","M2","one","K2","M4","M2","M4","M6"], TSP = [0.0410686,0.0821373,0.5443747,1.0980331,13.3986609,13.9430356,14.9589314,15.0,15.0410686,15.5854433,16.1391017,27.8953548,27.9682084,28.4397295,28.5125831,28.9841042,29.5284789,29.9589333,30.0,30.0821373,42.9271398,43.4761563,44.0251729,57.4238337,57.9682084,58.9841042,60.0,86.9523127,87.9682084], TNK = ['1','1','Mm','Mf','O1','O1','1','1','K1','J1','OO1','M2','M2','M2','M2','M2','M2','1','1','K2','MO3','M3','MK3','M4','M4','M2','1','M6','M4'], TX = [110,-4,-8.1,-0.2,0.6,-0.1,0.8,0.7,-0.1,0.4,3.8,-0.3,18.9,-7.8,-0.4,-0.2,-0.5,-23,7,-1.2,0.1,0.2,0.8,0.2,0.8,1.2,0.1,2.5,5.7,1.2,-0.3,15.4,37.7,-0.4,-1.5,-0.9,0.6,-19.7,3.3,4.5,-3.1,0,0.3,0.8,0.3,-0.3,0.1,0,0.1,0.5,0.3,-0.4,0.1,0,-0.3,0,0,0.1,0.1], TEP = Date.UTC(2026, 0, 1, -9);
  var R = Math.PI / 180, KT = 1.94384, DAY = 864e5, JST = 324e5, c = Math.cos, s = Math.sin;
  var DIR = ['北', '北東', '東', '南東', '南', '南西', '西', '北西'], WD = '日月火水木金土';
  function nod(f, N) {
    var n = N * R, M2 = [1.0004 - .0373 * c(n) + .0002 * c(2 * n), -2.14 * s(n)];
    var O1 = [1.0089 + .1871 * c(n) - .0147 * c(2 * n) + .0014 * c(3 * n), 10.8 * s(n) - 1.34 * s(2 * n) + .19 * s(3 * n)];
    var K1 = [1.006 + .115 * c(n) - .0088 * c(2 * n) + .0006 * c(3 * n), -8.86 * s(n) + .68 * s(2 * n) - .07 * s(3 * n)];
    switch (f) {
      case 'M2': return M2; case 'O1': return O1; case 'K1': return K1;
      case 'K2': return [1.0241 + .2863 * c(n) + .0083 * c(2 * n) - .0015 * c(3 * n), -17.74 * s(n) + .68 * s(2 * n) - .04 * s(3 * n)];
      case 'J1': return [1.1029 + .1676 * c(n) - .017 * c(2 * n) + .0016 * c(3 * n), -12.94 * s(n) + 1.34 * s(2 * n) - .19 * s(3 * n)];
      case 'OO1': return [1.1027 + .6504 * c(n) + .0317 * c(2 * n) - .0014 * c(3 * n), -36.68 * s(n) + 4.02 * s(2 * n) - .57 * s(3 * n)];
      case 'Mm': return [1 - .13 * c(n), 0]; case 'Mf': return [1.043 + .414 * c(n), -23.7 * s(n)];
      case 'M4': return [M2[0] * M2[0], 2 * M2[1]]; case 'M6': return [Math.pow(M2[0], 3), 3 * M2[1]]; case 'M3': return [Math.pow(M2[0], 1.5), 1.5 * M2[1]];
      case 'MO3': return [M2[0] * O1[0], M2[1] + O1[1]]; case 'MK3': return [M2[0] * K1[0], M2[1] + K1[1]];
    }
    return [1, 0];
  }
  function fac(ms) {
    var t = (ms - Date.UTC(2000, 0, 1, 12)) / 36e5, T = t / 876600;
    var S = 218.3164477 + 481267.88123421 * T, h = 280.46646 + 36000.76983 * T, p = 83.3532465 + 4069.0137287 * T, N = 125.04452 - 1934.136261 * T;
    var a = [15 * ((((t + 12) % 24) + 24) % 24) + 180 + h - S, S, h, p, -N, 282.93735 + 1.71946 * T];
    return D.map(function (d, j) { var V = PH[j], q = nod(ND[j], N); for (var k = 0; k < 6; k++) V += d[k] * a[k]; V = (V + q[1]) * R; return [q[0] * c(V), q[0] * s(V)]; });
  }
  function uv(C, F) { var u = C[0], v = C[1]; for (var j = 0; j < 12; j++) { var k = 2 + 4 * j; u += C[k] * F[j][0] + C[k + 1] * F[j][1]; v += C[k + 2] * F[j][0] + C[k + 3] * F[j][1]; } return [u / 1000, v / 1000]; }
  function flow(C, F) { var q = uv(C, F); return { kn: Math.sqrt(q[0] * q[0] + q[1] * q[1]) * KT, deg: (Math.atan2(q[0], q[1]) / R + 360) % 360 }; }
  function tide(ms, N) { var t = (ms - TEP) / 36e5, h = TX[0]; for (var i = 0; i < TSP.length; i++) { var q = nod(TNK[i], N), a = (TSP[i] * t + q[1]) * R; h += q[0] * (TX[1 + 2 * i] * c(a) + TX[2 + 2 * i] * s(a)); } return h; }
  /* 山と谷。step 分刻み。前後の差が小さい揺れは除く */
  function peaks(v, min) {
    var e = [], i;
    for (i = 1; i < v.length - 1; i++) { if (v[i] > v[i - 1] && v[i] >= v[i + 1]) e.push([i, 1]); else if (v[i] < v[i - 1] && v[i] <= v[i + 1]) e.push([i, 0]); }
    for (;;) { var b = -1, m = min; for (i = 0; i < e.length - 1; i++) { var d = Math.abs(v[e[i][0]] - v[e[i + 1][0]]); if (d < m) { m = d; b = i; } } if (b < 0) return e; e.splice(b, 2); }
  }
  function day(ms) { /* その日（日本時間）の表。前後3時間も計算して端の山谷を確かめる */
    var st = 5, a = -36, n = 288 + 72, F = [], t = [], i, N = 125.04452 - 1934.136261 * ((ms - Date.UTC(2000, 0, 1, 12)) / 36e5 / 876600);
    for (i = 0; i <= n; i++) { var x = ms + (a + i) * st * 6e4; F.push(fac(x)); t.push(tide(x, N)); }
    var inDay = function (e) { var k = e[0] + a; return k >= 0 && k < 288; };
    return {
      tide: peaks(t, 2).filter(inDay).map(function (e) { return { m: (e[0] + a) * st, hi: e[1], cm: Math.round(t[e[0]]) }; }),
      pts: P.map(function (p) {
        var f = F.map(function (q) { return flow(p.c, q); }), k = f.map(function (q) { return q.kn; });
        return {
          n: p.n, ev: peaks(k, .04).filter(inDay).map(function (e) { var q = f[e[0]]; return { m: (e[0] + a) * st, hi: e[1], kn: q.kn, deg: q.deg }; }),
          h: Array.apply(null, Array(24)).map(function (_, h) { return f[h * 12 - a]; })
        };
      })
    };
  }
  function hm(m) { return Math.floor(m / 60) + ':' + ('0' + m % 60).slice(-2); }
  function dir(d) { return DIR[Math.round(d / 45) % 8]; }
  function arrow(d) { return '<i style="transform:rotate(' + Math.round(d) + 'deg)" aria-hidden="true">↑</i>'; }
  function today() { return Math.floor((Date.now() + JST) / DAY) * DAY - JST; }
  function rows(R1, hi) {
    return R1.pts.map(function (p) {
      var e = p.ev.filter(function (x) { return x.hi === hi; }), o = '<tr><th scope="row">' + p.n + '</th>';
      for (var i = 0; i < 4; i++) o += '<td>' + (e[i] ? '<b>' + hm(e[i].m) + '</b>' + (hi ? '<small>' + arrow(e[i].deg) + dir(e[i].deg) + 'へ<br>' + e[i].kn.toFixed(1) + 'kn</small>' : '') : '') + '</td>';
      return o + '</tr>';
    }).join('');
  }
  function draw(el, ms) {
    var r = day(ms), d = new Date(ms + JST), is = ms === today(), now = is ? Math.floor((Date.now() - ms) / 36e5) : -1, q = function (x) { return el.querySelector(x); };
    q('.d').textContent = (is ? '今日 ' : '') + (d.getUTCMonth() + 1) + '月' + d.getUTCDate() + '日（' + WD.charAt(d.getUTCDay()) + '）';
    q('input').value = d.toISOString().slice(0, 10);
    q('.t').innerHTML = r.tide.map(function (e) { return '<span>' + (e.hi ? '満潮' : '干潮') + ' <b>' + hm(e.m) + '</b></span>'; }).join('');
    q('.s1').innerHTML = rows(r, 0); q('.s2').innerHTML = rows(r, 1);
    var o = ''; for (var h = 0; h < 24; h++) o += '<tr' + (h === now ? ' class="now"' : '') + '><th scope="row">' + h + '時</th>' + r.pts.map(function (p) {
      var f = p.h[h], w = f.kn < .1; return '<td' + (w ? ' class="w"' : '') + ' title="' + (w ? 'ほぼ緩む' : dir(f.deg) + 'へ') + '">' + (w ? '−' : arrow(f.deg) + ' ' + f.kn.toFixed(1)) + '</td>'; }).join('') + '</tr>';
    q('.s3').innerHTML = o;
  }
  window.cfShio = { day: day, P: P };
  function init(el) {
    var ms = today(), go = function (x) { ms = x; draw(el, ms); };
    el.querySelector('.pv').onclick = function () { go(ms - DAY); }; el.querySelector('.nx').onclick = function () { go(ms + DAY); }; el.querySelector('.td').onclick = function () { go(today()); };
    el.querySelector('input').onchange = function () { var v = Date.parse(this.value + 'T00:00:00Z'); if (!isNaN(v)) go(v - JST); };
    el.querySelector('.hd').innerHTML = '<th></th>' + P.map(function (p) { return '<th scope="col">' + p.n.replace('（馬堀沖）', '') + '</th>'; }).join('');
    go(ms); el.classList.add('ok');
  }
  function all() { Array.prototype.forEach.call(document.querySelectorAll('.cf-shio:not(.ok)'), init); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', all); else all();
})();
