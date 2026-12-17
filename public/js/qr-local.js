/*
 * مولّد QR محلي بسيط (وضع البايت، تصحيح خطأ M، إصدارات 1-10)
 * مكتوب لهذا المشروع حتى تعمل ملصقات القاعات بدون إنترنت أو خدمة خارجية.
 * الاستخدام: QrLocal.draw(element, text, sizePx)
 */
(function (global) {
  'use strict';

  // [إجمالي كلمات الإصدار، كلمات تصحيح لكل كتلة، [[عدد الكتل، كلمات بيانات كل كتلة], ...]]
  var EC_M = {
    1: [26, 10, [[1, 16]]],
    2: [44, 16, [[1, 28]]],
    3: [70, 26, [[1, 44]]],
    4: [100, 18, [[2, 32]]],
    5: [134, 24, [[2, 43]]],
    6: [172, 16, [[4, 27]]],
    7: [196, 18, [[4, 31]]],
    8: [242, 22, [[2, 38], [2, 39]]],
    9: [292, 22, [[3, 36], [2, 37]]],
    10: [346, 26, [[4, 43], [1, 44]]]
  };
  var ALIGN = {
    1: [], 2: [6, 18], 3: [6, 22], 4: [6, 26], 5: [6, 30],
    6: [6, 34], 7: [6, 22, 38], 8: [6, 24, 42], 9: [6, 26, 46], 10: [6, 28, 50]
  };
  var REMAINDER = { 1: 0, 2: 7, 3: 7, 4: 7, 5: 7, 6: 7, 7: 0, 8: 0, 9: 0, 10: 0 };

  // جداول GF(256) بمولّد 0x11d
  var EXP = new Array(512), LOG = new Array(256);
  (function () {
    var x = 1;
    for (var i = 0; i < 255; i++) {
      EXP[i] = x; LOG[x] = i;
      x <<= 1;
      if (x & 0x100) x ^= 0x11d;
    }
    for (var j = 255; j < 512; j++) EXP[j] = EXP[j - 255];
  })();
  function gfMul(a, b) { return (a === 0 || b === 0) ? 0 : EXP[LOG[a] + LOG[b]]; }

  function rsGenerator(degree) {
    var poly = [1];
    for (var i = 0; i < degree; i++) {
      var next = new Array(poly.length + 1).fill(0);
      for (var j = 0; j < poly.length; j++) {
        next[j] ^= gfMul(poly[j], EXP[i]);
        next[j + 1] ^= poly[j];
      }
      poly = next;
    }
    return poly; // معاملات بترتيب تصاعدي، الأخير 1
  }

  function rsRemainder(data, ecLen) {
    var gen = rsGenerator(ecLen);
    var rem = new Array(ecLen).fill(0);
    for (var i = 0; i < data.length; i++) {
      var factor = data[i] ^ rem.shift();
      rem.push(0);
      if (factor !== 0) {
        for (var j = 0; j < ecLen; j++) {
          rem[j] ^= gfMul(gen[ecLen - 1 - j], factor);
        }
      }
    }
    return rem;
  }

  function utf8Bytes(text) {
    var bytes = [];
    for (var i = 0; i < text.length; i++) {
      var c = text.codePointAt(i);
      if (c > 0xffff) i++;
      if (c < 0x80) bytes.push(c);
      else if (c < 0x800) bytes.push(0xc0 | (c >> 6), 0x80 | (c & 0x3f));
      else if (c < 0x10000) bytes.push(0xe0 | (c >> 12), 0x80 | ((c >> 6) & 0x3f), 0x80 | (c & 0x3f));
      else bytes.push(0xf0 | (c >> 18), 0x80 | ((c >> 12) & 0x3f), 0x80 | ((c >> 6) & 0x3f), 0x80 | (c & 0x3f));
    }
    return bytes;
  }

  function dataCapacity(version) {
    return EC_M[version][2].reduce(function (sum, g) { return sum + g[0] * g[1]; }, 0);
  }

  function pickVersion(byteLen) {
    for (var v = 1; v <= 10; v++) {
      var lenBits = v <= 9 ? 8 : 16;
      if (4 + lenBits + byteLen * 8 <= dataCapacity(v) * 8) return v;
    }
    throw new Error('QrLocal: text too long');
  }

  function encodeDataCodewords(bytes, version) {
    var capacity = dataCapacity(version);
    var bits = [];
    function put(value, length) {
      for (var i = length - 1; i >= 0; i--) bits.push((value >>> i) & 1);
    }
    put(0x4, 4); // وضع البايت
    put(bytes.length, version <= 9 ? 8 : 16);
    bytes.forEach(function (b) { put(b, 8); });
    var capBits = capacity * 8;
    put(0, Math.min(4, capBits - bits.length));
    while (bits.length % 8 !== 0) bits.push(0);
    var pads = [0xec, 0x11], p = 0;
    while (bits.length < capBits) { put(pads[p % 2], 8); p++; }
    var out = [];
    for (var i = 0; i < bits.length; i += 8) {
      var byte = 0;
      for (var j = 0; j < 8; j++) byte = (byte << 1) | bits[i + j];
      out.push(byte);
    }
    return out;
  }

  function interleave(dataCodewords, version) {
    var ecLen = EC_M[version][1];
    var blocks = [], offset = 0;
    EC_M[version][2].forEach(function (group) {
      for (var i = 0; i < group[0]; i++) {
        var data = dataCodewords.slice(offset, offset + group[1]);
        offset += group[1];
        blocks.push({ data: data, ec: rsRemainder(data, ecLen) });
      }
    });
    var out = [];
    var maxData = Math.max.apply(null, blocks.map(function (b) { return b.data.length; }));
    for (var i = 0; i < maxData; i++) {
      blocks.forEach(function (b) { if (i < b.data.length) out.push(b.data[i]); });
    }
    for (var j = 0; j < ecLen; j++) {
      blocks.forEach(function (b) { out.push(b.ec[j]); });
    }
    return out;
  }

  function formatBits(mask) {
    // مؤشر تصحيح M = 00، ثم BCH(15,5) بمولّد 0x537 وقناع 0x5412
    var data = (0 << 3) | mask;
    var rem = data;
    for (var i = 0; i < 10; i++) rem = (rem << 1) ^ (((rem >>> 9) & 1) ? 0x537 : 0);
    return (((data << 10) | rem) ^ 0x5412) & 0x7fff;
  }

  function versionBits(version) {
    var rem = version;
    for (var i = 0; i < 12; i++) rem = (rem << 1) ^ (((rem >>> 11) & 1) ? 0x1f25 : 0);
    return ((version << 12) | rem) & 0x3ffff;
  }

  function buildMatrix(version, codewords, mask) {
    var size = version * 4 + 17;
    var modules = [], reserved = [];
    for (var r = 0; r < size; r++) {
      modules.push(new Array(size).fill(false));
      reserved.push(new Array(size).fill(false));
    }
    function set(row, col, dark) {
      if (row >= 0 && row < size && col >= 0 && col < size) {
        modules[row][col] = !!dark;
        reserved[row][col] = true;
      }
    }
    function finder(row, col) {
      for (var dr = -1; dr <= 7; dr++) {
        for (var dc = -1; dc <= 7; dc++) {
          var dark = (dr >= 0 && dr <= 6 && (dc === 0 || dc === 6))
            || (dc >= 0 && dc <= 6 && (dr === 0 || dr === 6))
            || (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4);
          set(row + dr, col + dc, dark);
        }
      }
    }
    finder(0, 0); finder(0, size - 7); finder(size - 7, 0);

    // خطوط التوقيت
    for (var i = 8; i < size - 8; i++) {
      set(6, i, i % 2 === 0);
      set(i, 6, i % 2 === 0);
    }

    // أنماط المحاذاة (تتخطى زوايا الباحث)
    var centers = ALIGN[version];
    centers.forEach(function (row) {
      centers.forEach(function (col) {
        var nearFinder = (row <= 8 && col <= 8) || (row <= 8 && col >= size - 9) || (row >= size - 9 && col <= 8);
        if (nearFinder) return;
        for (var dr = -2; dr <= 2; dr++) {
          for (var dc = -2; dc <= 2; dc++) {
            set(row + dr, col + dc, Math.max(Math.abs(dr), Math.abs(dc)) !== 1);
          }
        }
      });
    });

    // حجز مناطق معلومات الصيغة والإصدار + الوحدة الداكنة
    for (var f = 0; f < 9; f++) {
      if (f !== 6) { reserved[8][f] = true; reserved[f][8] = true; }
    }
    for (var g = 0; g < 8; g++) {
      reserved[8][size - 1 - g] = true;
      reserved[size - 1 - g][8] = true;
    }
    set(size - 8, 8, true);
    if (version >= 7) {
      for (var v = 0; v < 6; v++) {
        for (var w = 0; w < 3; w++) {
          reserved[v][size - 11 + w] = true;
          reserved[size - 11 + w][v] = true;
        }
      }
    }

    // وضع البيانات بتعرج من الأسفل يمين
    var bits = [];
    codewords.forEach(function (byte) {
      for (var b = 7; b >= 0; b--) bits.push((byte >>> b) & 1);
    });
    for (var rem = 0; rem < REMAINDER[version]; rem++) bits.push(0);

    var bitIndex = 0, upward = true;
    for (var col = size - 1; col > 0; col -= 2) {
      if (col === 6) col--;
      for (var step = 0; step < size; step++) {
        var row = upward ? size - 1 - step : step;
        for (var dc = 0; dc < 2; dc++) {
          var c = col - dc;
          if (reserved[row][c]) continue;
          var dark = bitIndex < bits.length ? bits[bitIndex] === 1 : false;
          bitIndex++;
          if (maskBit(mask, row, c)) dark = !dark;
          modules[row][c] = dark;
        }
      }
      upward = !upward;
    }

    // معلومات الصيغة
    var fmt = formatBits(mask);
    function fmtBit(i) { return ((fmt >>> i) & 1) === 1; }
    var positions1 = [[8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
      [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8]];
    positions1.forEach(function (pos, i) { modules[pos[0]][pos[1]] = fmtBit(14 - i); });
    for (var k = 0; k < 8; k++) modules[8][size - 1 - k] = fmtBit(14 - k);
    for (var m = 0; m < 7; m++) modules[size - 7 + m][8] = fmtBit(6 - m);
    modules[size - 8][8] = true;

    // معلومات الإصدار
    if (version >= 7) {
      var vb = versionBits(version);
      for (var n = 0; n < 18; n++) {
        var darkBit = ((vb >>> n) & 1) === 1;
        modules[Math.floor(n / 3)][size - 11 + (n % 3)] = darkBit;
        modules[size - 11 + (n % 3)][Math.floor(n / 3)] = darkBit;
      }
    }
    return modules;
  }

  function maskBit(mask, row, col) {
    switch (mask) {
      case 0: return (row + col) % 2 === 0;
      case 1: return row % 2 === 0;
      case 2: return col % 3 === 0;
      case 3: return (row + col) % 3 === 0;
      case 4: return (Math.floor(row / 2) + Math.floor(col / 3)) % 2 === 0;
      case 5: return ((row * col) % 2) + ((row * col) % 3) === 0;
      case 6: return (((row * col) % 2) + ((row * col) % 3)) % 2 === 0;
      case 7: return (((row + col) % 2) + ((row * col) % 3)) % 2 === 0;
      default: return false;
    }
  }

  function penalty(modules) {
    var size = modules.length, score = 0, r, c, run, color;
    // القاعدة 1: تتابعات بنفس اللون بالصفوف والأعمدة
    for (r = 0; r < size; r++) {
      run = 1; color = modules[r][0];
      for (c = 1; c < size; c++) {
        if (modules[r][c] === color) run++;
        else { if (run >= 5) score += run - 2; run = 1; color = modules[r][c]; }
      }
      if (run >= 5) score += run - 2;
    }
    for (c = 0; c < size; c++) {
      run = 1; color = modules[0][c];
      for (r = 1; r < size; r++) {
        if (modules[r][c] === color) run++;
        else { if (run >= 5) score += run - 2; run = 1; color = modules[r][c]; }
      }
      if (run >= 5) score += run - 2;
    }
    // القاعدة 2: مربعات 2x2 بنفس اللون
    for (r = 0; r < size - 1; r++) {
      for (c = 0; c < size - 1; c++) {
        if (modules[r][c] === modules[r][c + 1]
          && modules[r][c] === modules[r + 1][c]
          && modules[r][c] === modules[r + 1][c + 1]) score += 3;
      }
    }
    // القاعدة 3: نمط يشبه الباحث
    var pattern = [true, false, true, true, true, false, true, false, false, false, false];
    var patternRev = pattern.slice().reverse();
    function matches(line, start, pat) {
      for (var i = 0; i < pat.length; i++) if (line[start + i] !== pat[i]) return false;
      return true;
    }
    for (r = 0; r < size; r++) {
      for (c = 0; c + 11 <= size; c++) {
        if (matches(modules[r], c, pattern) || matches(modules[r], c, patternRev)) score += 40;
      }
    }
    for (c = 0; c < size; c++) {
      var column = modules.map(function (row) { return row[c]; });
      for (r = 0; r + 11 <= size; r++) {
        if (matches(column, r, pattern) || matches(column, r, patternRev)) score += 40;
      }
    }
    // القاعدة 4: نسبة الوحدات الداكنة
    var dark = 0;
    modules.forEach(function (row) { row.forEach(function (cell) { if (cell) dark++; }); });
    var percent = dark * 100 / (size * size);
    score += Math.floor(Math.abs(percent - 50) / 5) * 10;
    return score;
  }

  function matrix(text) {
    var bytes = utf8Bytes(String(text));
    var version = pickVersion(bytes.length);
    var codewords = interleave(encodeDataCodewords(bytes, version), version);
    var best = null, bestScore = Infinity;
    for (var mask = 0; mask < 8; mask++) {
      var candidate = buildMatrix(version, codewords, mask);
      var score = penalty(candidate);
      if (score < bestScore) { bestScore = score; best = candidate; }
    }
    return best;
  }

  function draw(element, text, sizePx) {
    var modules = matrix(text);
    var size = modules.length;
    var quiet = 4;
    var total = size + quiet * 2;
    var svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + total + ' ' + total + '"'
      + ' width="' + (sizePx || 220) + '" height="' + (sizePx || 220) + '" role="img" aria-label="QR">'
      + '<rect width="' + total + '" height="' + total + '" fill="#ffffff"/>';
    for (var r = 0; r < size; r++) {
      for (var c = 0; c < size; c++) {
        if (modules[r][c]) {
          svg += '<rect x="' + (c + quiet) + '" y="' + (r + quiet) + '" width="1" height="1" fill="#000000"/>';
        }
      }
    }
    svg += '</svg>';
    element.innerHTML = svg;
  }

  global.QrLocal = { draw: draw, matrix: matrix };
})(typeof window !== 'undefined' ? window : globalThis);
