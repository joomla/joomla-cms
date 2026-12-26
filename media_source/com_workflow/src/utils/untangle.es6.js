/**
 * untangle.mjs — drawing a directed graph with boxes and right-angled lines,
 * with as few crossings as possible.
 *
 * General purpose: no dependencies, no DOM. A graph is
 *   { nodes: [{ id, width, height, label? }], edges: [{ id, source, target, label? }] }
 *
 * What it offers:
 *   crossingNumber(graph)      how many crossings are unavoidable (exact for small graphs)
 *   isPlanar / planarFaces     planarity test (Demoucron–Malgrange–Pertuiset per biconnected block)
 *   layeredLayout(graph)       Sugiyama-style placement: cycles broken, layers, crossing-minimal order
 *   routeEdges(rects, edges)   orthogonal routing: sides, spread ports, detours, separate lanes, labels
 *   measure(routes, rects)     crossings, overlapping segments, lines through boxes, bends, length
 *   improveLayout(...)         local search on a grid until the drawing reaches the crossing number
 *   layoutGraph(graph)         all of the above in one call
 */

/* ------------------------------------------------------------------ */
/* 1. The undirected skeleton                                          */
/* ------------------------------------------------------------------ */

/**
 * Crossings do not care about direction, parallel edges or loops: two transitions
 * between the same stages can be drawn side by side, a loop next to its box.
 * So crossings are counted on the simple undirected graph underneath.
 */
export function skeleton(graph) {
  const ids = graph.nodes.map((n) => String(n.id));
  const index = new Map(ids.map((id, i) => [id, i]));
  const adj = ids.map(() => new Set());
  for (const e of graph.edges) {
    const a = index.get(String(e.source));
    const b = index.get(String(e.target));
    if (a === undefined || b === undefined || a === b) continue;
    adj[a].add(b);
    adj[b].add(a);
  }
  const edges = [];
  adj.forEach((set, a) => set.forEach((b) => { if (a < b) edges.push([a, b]); }));
  return { n: ids.length, ids, edges };
}

function adjacency(n, edges) {
  const adj = Array.from({ length: n }, () => []);
  for (const [a, b] of edges) { adj[a].push(b); adj[b].push(a); }
  return adj;
}

/* ------------------------------------------------------------------ */
/* 2. Planarity                                                        */
/* ------------------------------------------------------------------ */

/** Splits a graph into biconnected blocks (Hopcroft–Tarjan), each a list of edges. */
export function biconnectedBlocks(n, edges) {
  const adj = adjacency(n, edges);
  const disc = new Array(n).fill(-1);
  const low = new Array(n).fill(0);
  const stack = [];
  const blocks = [];
  let time = 0;

  const visit = (u, parent) => {
    disc[u] = low[u] = time++;
    for (const v of adj[u]) {
      if (disc[v] === -1) {
        stack.push([u, v]);
        visit(v, u);
        low[u] = Math.min(low[u], low[v]);
        if (low[v] >= disc[u]) {
          const block = [];
          let e;
          do { e = stack.pop(); block.push(e); } while (!(e[0] === u && e[1] === v));
          blocks.push(block);
        }
      } else if (v !== parent && disc[v] < disc[u]) {
        stack.push([u, v]);
        low[u] = Math.min(low[u], disc[v]);
      }
    }
  };
  for (let i = 0; i < n; i++) if (disc[i] === -1) visit(i, -1);
  return blocks;
}

const key = (a, b) => (a < b ? `${a}-${b}` : `${b}-${a}`);

function findCycle(adj, start) {
  const parent = new Map([[start, -1]]);
  const stack = [start];
  const order = [];
  while (stack.length) {
    const u = stack.pop();
    order.push(u);
    for (const v of adj.get(u)) {
      if (v === parent.get(u)) continue;
      if (parent.has(v)) {
        // back edge u–v: walk both up to their common ancestor
        const up = (x) => { const p = []; while (x !== -1) { p.push(x); x = parent.get(x); } return p; };
        const pu = up(u);
        const pv = up(v);
        const common = pu.find((x) => pv.includes(x));
        const a = pu.slice(0, pu.indexOf(common) + 1);
        const b = pv.slice(0, pv.indexOf(common)).reverse();
        return [...a, ...b];
      }
      parent.set(v, u);
      stack.push(v);
    }
  }
  return null;
}

/**
 * Demoucron–Malgrange–Pertuiset on one biconnected block.
 * Start with a cycle (two faces: inside and outside). Repeatedly look at the
 * "fragments" not yet drawn; a fragment fits in a face when all the places where
 * it touches the drawing lie on that face. A fragment that fits nowhere proves
 * the block non-planar. Otherwise draw a path of the fragment through a face,
 * preferring a fragment that fits in one face only. Returns the faces, or null.
 */
export function dmp(blockEdges) {
  if (blockEdges.length < 3) return [blockEdges.flat()];
  const adj = new Map();
  for (const [a, b] of blockEdges) {
    if (!adj.has(a)) adj.set(a, []);
    if (!adj.has(b)) adj.set(b, []);
    adj.get(a).push(b);
    adj.get(b).push(a);
  }
  const cycle = findCycle(adj, blockEdges[0][0]);
  const inV = new Set(cycle);
  const inE = new Set(cycle.map((v, i) => key(v, cycle[(i + 1) % cycle.length])));
  let faces = [cycle.slice(), cycle.slice().reverse()];

  while (inE.size < blockEdges.length) {
    const fragments = [];
    for (const [a, b] of blockEdges) {
      if (inV.has(a) && inV.has(b) && !inE.has(key(a, b))) fragments.push({ attach: [a, b], path: [a, b] });
    }
    const seen = new Set();
    for (const v of adj.keys()) {
      if (inV.has(v) || seen.has(v)) continue;
      const comp = new Set([v]);
      const attach = new Set();
      const queue = [v];
      seen.add(v);
      while (queue.length) {
        const u = queue.shift();
        for (const w of adj.get(u)) {
          if (inV.has(w)) attach.add(w);
          else if (!comp.has(w)) { comp.add(w); seen.add(w); queue.push(w); }
        }
      }
      fragments.push({ attach: [...attach], comp });
    }

    let chosen = null;
    let face = null;
    for (const fr of fragments) {
      const fits = faces.filter((f) => fr.attach.every((a) => f.includes(a)));
      if (fits.length === 0) return null;
      if (!chosen || fits.length === 1) {
        chosen = fr;
        face = fits[0];
        if (fits.length === 1) break;
      }
    }

    let path = chosen.path;
    if (!path) {
      // a path through the fragment from one attachment to another
      const a = chosen.attach[0];
      const prev = new Map();
      const queue = [];
      for (const w of adj.get(a)) if (chosen.comp.has(w)) { prev.set(w, a); queue.push(w); }
      let end = null;
      while (queue.length && end === null) {
        const u = queue.shift();
        for (const w of adj.get(u)) {
          if (w !== a && inV.has(w)) { prev.set(w, u); end = w; break; }
          if (chosen.comp.has(w) && !prev.has(w)) { prev.set(w, u); queue.push(w); }
        }
      }
      path = [end];
      while (path[0] !== a) path.unshift(prev.get(path[0]));
    }

    const a = path[0];
    const b = path.at(-1);
    const inner = path.slice(1, -1);
    const i = face.indexOf(a);
    const rot = face.slice(i).concat(face.slice(0, i));
    const j = rot.indexOf(b);
    const f1 = [...rot.slice(0, j + 1), ...inner.slice().reverse()];
    const f2 = [...rot.slice(j), a, ...inner];
    faces = faces.filter((f) => f !== face).concat([f1, f2]);
    path.forEach((v) => inV.add(v));
    for (let k = 0; k + 1 < path.length; k++) inE.add(key(path[k], path[k + 1]));
  }
  return faces;
}

/** Faces of a plane drawing per block, or null when the graph is not planar. */
export function planarFaces(n, edges) {
  if (n >= 3 && edges.length > 3 * n - 6) return null;
  const result = [];
  for (const block of biconnectedBlocks(n, edges)) {
    const faces = dmp(block);
    if (!faces) return null;
    result.push(faces);
  }
  return result;
}

export const isPlanar = (n, edges) => planarFaces(n, edges) !== null;

/* ------------------------------------------------------------------ */
/* 3. The crossing number                                              */
/* ------------------------------------------------------------------ */

/** Length of the shortest cycle (Infinity for a forest). */
export function girth(n, edges) {
  const adj = adjacency(n, edges);
  let best = Infinity;
  for (let s = 0; s < n; s++) {
    const dist = new Array(n).fill(-1);
    const par = new Array(n).fill(-1);
    dist[s] = 0;
    const queue = [s];
    while (queue.length) {
      const u = queue.shift();
      for (const v of adj[u]) {
        if (dist[v] === -1) {
          dist[v] = dist[u] + 1;
          par[v] = u;
          queue.push(v);
        } else if (par[u] !== v) {
          best = Math.min(best, dist[u] + dist[v] + 1);
        }
      }
    }
  }
  return best;
}

/**
 * Euler's formula gives a lower bound: a plane graph with girth g has at most
 * g/(g-2) * (n-2) edges, and every crossing we turn into a vertex buys one edge.
 */
export function eulerLowerBound(n, edges) {
  const g = girth(n, edges);
  if (!Number.isFinite(g) || n < 3) return 0;
  const maxPlane = Math.floor((g / (g - 2)) * (n - 2));
  return Math.max(0, edges.length - maxPlane);
}

function* combinations(count, k, start = 0, picked = []) {
  if (picked.length === k) { yield picked.slice(); return; }
  for (let i = start; i <= count - (k - picked.length); i++) {
    picked.push(i);
    yield* combinations(count, k, i + 1, picked);
    picked.pop();
  }
}

function* permutations(items) {
  if (items.length <= 1) { yield items.slice(); return; }
  for (let i = 0; i < items.length; i++) {
    const rest = items.slice(0, i).concat(items.slice(i + 1));
    for (const p of permutations(rest)) yield [items[i], ...p];
  }
}

/**
 * The crossing number cr(G): the fewest crossings of any drawing.
 * Exact search: for k = lower bound, lower bound + 1, ... try every way to let k
 * pairs of non-adjacent edges cross (an optimal drawing never crosses adjacent
 * edges and crosses a pair at most once). A crossing becomes a new vertex of
 * degree 4; if the result is planar, k crossings suffice. NP-hard in general,
 * so the search has a budget; beyond it the answer is a range.
 */
export function crossingNumber(graph, { maxCrossings = 4, budget = 200000 } = {}) {
  const { n, edges } = skeleton(graph);
  const lowerBound = eulerLowerBound(n, edges);
  if (isPlanar(n, edges)) return { crossingNumber: 0, lowerBound, exact: true, crossings: [] };

  const pairs = [];
  for (let i = 0; i < edges.length; i++) {
    for (let j = i + 1; j < edges.length; j++) {
      const [a, b] = edges[i];
      const [c, d] = edges[j];
      if (a !== c && a !== d && b !== c && b !== d) pairs.push([i, j]);
    }
  }

  let tried = 0;
  for (let k = Math.max(1, lowerBound); k <= maxCrossings; k++) {
    for (const combo of combinations(pairs.length, k)) {
      // which crossings lie on which edge
      const onEdge = new Map();
      combo.forEach((p, c) => {
        for (const e of pairs[p]) {
          if (!onEdge.has(e)) onEdge.set(e, []);
          onEdge.get(e).push(n + c);
        }
      });
      const multi = [...onEdge.entries()];
      // every order of the crossings along an edge that has several
      const orders = multi.map(([, cs]) => [...permutations(cs)]);
      const idx = orders.map(() => 0);
      for (;;) {
        tried++;
        if (tried > budget) {
          return { crossingNumber: null, lowerBound: k, exact: false, tried };
        }
        const planarized = [];
        edges.forEach((e, i) => { if (!onEdge.has(i)) planarized.push(e); });
        multi.forEach(([e], m) => {
          const chain = [edges[e][0], ...orders[m][idx[m]], edges[e][1]];
          for (let s = 0; s + 1 < chain.length; s++) planarized.push([chain[s], chain[s + 1]]);
        });
        if (isPlanar(n + k, planarized)) {
          return {
            crossingNumber: k,
            lowerBound,
            exact: true,
            tried,
            crossings: combo.map((p) => pairs[p].map((e) => edges[e])),
          };
        }
        let m = 0;
        while (m < idx.length && ++idx[m] === orders[m].length) { idx[m] = 0; m++; }
        if (m === idx.length) break;
      }
    }
  }
  return { crossingNumber: null, lowerBound: maxCrossings + 1, exact: false, tried };
}

/* ------------------------------------------------------------------ */
/* 4. Layered layout (Sugiyama)                                        */
/* ------------------------------------------------------------------ */

function countLayerCrossings(upperPos, lowerPos, links) {
  // links: [u, l] pairs; crossings = pairs with opposite order
  let c = 0;
  for (let i = 0; i < links.length; i++) {
    for (let j = i + 1; j < links.length; j++) {
      const du = upperPos.get(links[i][0]) - upperPos.get(links[j][0]);
      const dl = lowerPos.get(links[i][1]) - lowerPos.get(links[j][1]);
      if (du * dl < 0) c++;
    }
  }
  return c;
}

const factorial = (k) => (k <= 1 ? 1 : k * factorial(k - 1));

/**
 * Places nodes in layers so that most edges point down.
 * 1. Break cycles: depth-first from the roots; an edge back to a node still on
 *    the stack is turned around (and drawn upwards later).
 * 2. Layers: longest path from the sources.
 * 3. Long edges get a dummy node per layer they pass.
 * 4. Order within layers: the crossings between two layers depend only on the
 *    order of those two layers, so dynamic programming over the layers finds the
 *    exact minimum when layers are small; otherwise barycenter sweeps.
 * 5. Coordinates: each node moves towards the average of its neighbours,
 *    keeping order and spacing.
 */
export function layeredLayout(graph, opts = {}) {
  const {
    roots = [], rankSep = 160, nodeSep = 80, dummyWidth = 20, exactLimit = 150000, horizontal = false,
  } = opts;
  const nodes = graph.nodes.map((n) => ({ ...n, id: String(n.id) }));
  const byId = new Map(nodes.map((n) => [n.id, n]));
  const size = (id) => {
    const n = byId.get(id);
    if (!n) return { w: dummyWidth, h: 0 };
    return horizontal ? { w: n.height, h: n.width } : { w: n.width, h: n.height };
  };

  // 1. cycle breaking
  const out = new Map(nodes.map((n) => [n.id, []]));
  const inDeg = new Map(nodes.map((n) => [n.id, 0]));
  for (const e of graph.edges) {
    const s = String(e.source);
    const t = String(e.target);
    if (s === t || !out.has(s) || !out.has(t)) continue;
    out.get(s).push(t);
    inDeg.set(t, inDeg.get(t) + 1);
  }
  const startOrder = [
    ...roots.map(String),
    ...nodes.filter((n) => inDeg.get(n.id) === 0).map((n) => n.id),
    ...nodes.map((n) => n.id),
  ];
  const state = new Map();
  const dfsOrder = [];
  const dag = new Set();
  const reversed = new Set();
  const visit = (u) => {
    state.set(u, 1);
    dfsOrder.push(u);
    for (const v of out.get(u)) {
      if (state.get(v) === 1) reversed.add(`${u}>${v}`);
      else {
        dag.add(`${u}>${v}`);
        if (!state.has(v)) visit(v);
      }
    }
    state.set(u, 2);
  };
  for (const id of startOrder) if (!state.has(id)) visit(id);

  const dagEdges = new Set();
  for (const k of dag) dagEdges.add(k);
  for (const k of reversed) {
    const [u, v] = k.split('>');
    if (!dag.has(`${u}>${v}`)) dagEdges.add(`${v}>${u}`);
  }
  // an edge u>v kept in the DAG and also present reversed is one pair
  const links = [...dagEdges].map((k) => k.split('>'));

  // 2. longest-path layering
  const rank = new Map(nodes.map((n) => [n.id, 0]));
  const indeg = new Map(nodes.map((n) => [n.id, 0]));
  const succ = new Map(nodes.map((n) => [n.id, []]));
  for (const [u, v] of links) { succ.get(u).push(v); indeg.set(v, indeg.get(v) + 1); }
  const queue = dfsOrder.filter((id) => indeg.get(id) === 0);
  while (queue.length) {
    const u = queue.shift();
    for (const v of succ.get(u)) {
      rank.set(v, Math.max(rank.get(v), rank.get(u) + 1));
      indeg.set(v, indeg.get(v) - 1);
      if (indeg.get(v) === 0) queue.push(v);
    }
  }

  // 3. dummy nodes
  const maxRank = Math.max(0, ...rank.values());
  const layers = Array.from({ length: maxRank + 1 }, () => []);
  for (const id of dfsOrder) layers[rank.get(id)].push(id);
  const segs = []; // [upper, lower] between adjacent layers
  let dummyCount = 0;
  for (const [u, v] of links) {
    let prev = u;
    for (let r = rank.get(u) + 1; r < rank.get(v); r++) {
      const d = `~${dummyCount++}`;
      rank.set(d, r);
      layers[r].push(d);
      segs.push([prev, d]);
      prev = d;
    }
    segs.push([prev, v]);
  }
  const between = layers.map((_, r) => segs.filter(([a]) => rank.get(a) === r));

  // 4. ordering
  const posMap = (layer) => new Map(layer.map((id, i) => [id, i]));
  const totalCrossings = (ls) => ls.slice(0, -1)
    .reduce((sum, l, r) => sum + countLayerCrossings(posMap(l), posMap(ls[r + 1]), between[r]), 0);

  let work = 0;
  for (let r = 0; r + 1 < layers.length; r++) work += factorial(layers[r].length) * factorial(layers[r + 1].length);
  let exact = false;
  if (work <= exactLimit) {
    // dynamic programming: best[r][perm] = fewest crossings down to layer r
    const perms = layers.map((l) => [...permutations(l)]);
    let best = perms[0].map((p) => ({ cost: 0, chain: [p] }));
    for (let r = 1; r < layers.length; r++) {
      best = perms[r].map((p) => {
        const lp = posMap(p);
        let top = null;
        for (const b of best) {
          const c = b.cost + countLayerCrossings(posMap(b.chain.at(-1)), lp, between[r - 1]);
          if (!top || c < top.cost) top = { cost: c, chain: [...b.chain, p] };
        }
        return top;
      });
    }
    const winner = best.reduce((a, b) => (b.cost < a.cost ? b : a));
    winner.chain.forEach((p, r) => { layers[r] = p; });
    exact = true;
  } else {
    // barycenter sweeps with the best order kept
    let bestLayers = layers.map((l) => l.slice());
    let bestCost = totalCrossings(layers);
    for (let iter = 0; iter < 24; iter++) {
      const down = iter % 2 === 0;
      const range = down ? [...layers.keys()].slice(1) : [...layers.keys()].reverse().slice(1);
      for (const r of range) {
        const ref = posMap(layers[down ? r - 1 : r + 1]);
        const bary = new Map(layers[r].map((id, i) => {
          const nb = (down ? between[r - 1] : between[r])
            .filter((s) => s[down ? 1 : 0] === id)
            .map((s) => ref.get(s[down ? 0 : 1]));
          return [id, nb.length ? nb.reduce((a, b) => a + b, 0) / nb.length : i];
        }));
        layers[r].sort((a, b) => bary.get(a) - bary.get(b));
      }
      const c = totalCrossings(layers);
      if (c < bestCost) { bestCost = c; bestLayers = layers.map((l) => l.slice()); }
    }
    bestLayers.forEach((l, r) => { layers[r] = l; });
  }
  const layerCrossings = totalCrossings(layers);

  // 5. coordinates (x = across the layers, y = along them)
  const x = new Map();
  layers.forEach((layer) => {
    let cursor = 0;
    for (const id of layer) {
      const w = size(id).w;
      x.set(id, cursor + w / 2);
      cursor += w + nodeSep;
    }
  });
  const neighbours = new Map();
  for (const [a, b] of segs) {
    if (!neighbours.has(a)) neighbours.set(a, []);
    if (!neighbours.has(b)) neighbours.set(b, []);
    neighbours.get(a).push(b);
    neighbours.get(b).push(a);
  }
  const gap = (a, b) => (size(a).w + size(b).w) / 2 + nodeSep;
  for (let iter = 0; iter < 12; iter++) {
    const order = iter % 2 === 0 ? layers : layers.slice().reverse();
    for (const layer of order) {
      const want = layer.map((id) => {
        const nb = (neighbours.get(id) || []);
        return nb.length ? nb.reduce((s, v) => s + x.get(v), 0) / nb.length : x.get(id);
      });
      // keep order and spacing, as close as possible to the wanted places
      const placed = want.slice();
      for (let i = 1; i < layer.length; i++) placed[i] = Math.max(placed[i], placed[i - 1] + gap(layer[i - 1], layer[i]));
      for (let i = layer.length - 2; i >= 0; i--) placed[i] = Math.min(placed[i], placed[i + 1] - gap(layer[i], layer[i + 1]));
      for (let i = 1; i < layer.length; i++) placed[i] = Math.max(placed[i], placed[i - 1] + gap(layer[i - 1], layer[i]));
      layer.forEach((id, i) => x.set(id, placed[i]));
    }
  }
  const minX = Math.min(...nodes.map((n) => x.get(n.id) - size(n.id).w / 2));
  const positions = {};
  for (const n of nodes) {
    const across = x.get(n.id) - minX - size(n.id).w / 2;
    const along = rank.get(n.id) * rankSep;
    positions[n.id] = horizontal ? { x: along, y: across } : { x: across, y: along };
  }
  return {
    positions,
    layers: layers.map((l) => l.filter((id) => byId.has(id))),
    reversed: [...reversed],
    flow: links,
    layerCrossings,
    exact,
  };
}

/**
 * Wraps a layered layout into rows, like the lines of a text: the stages in
 * reading order (layer by layer, in the crossing-minimal order), at most
 * maxPerRow stages a row, left to right, rows top to bottom. Every forward
 * edge then points to the right within a row, or down to a later row.
 */
export function wrappedLayout(graph, layered, opts = {}) {
  const {
    maxPerRow = 3, colSep = 100, rowSep = 140, labelSize = () => ({ w: 100, h: 24 }),
  } = opts;
  const byId = new Map(graph.nodes.map((n) => [String(n.id), n]));
  // room for the labels of the lines between two neighbours in a row
  const gap = (a, b) => Math.max(colSep, ...graph.edges
    .filter((e) => (String(e.source) === a && String(e.target) === b) || (String(e.source) === b && String(e.target) === a))
    .map((e) => labelSize(e).w + 40));
  const rows = [];
  for (const id of layered.layers.flat()) {
    if (!rows.length || rows.at(-1).length >= maxPerRow) rows.push([]);
    rows.at(-1).push(id);
  }
  const positions = {};
  let y = 0;
  for (const row of rows) {
    let x = 0;
    row.forEach((id, i) => {
      positions[id] = { x, y };
      if (i + 1 < row.length) x += byId.get(id).width + gap(id, row[i + 1]);
    });
    y += Math.max(...row.map((id) => byId.get(id).height)) + rowSep;
  }
  return { ...layered, positions, rows };
}

/* ------------------------------------------------------------------ */
/* 5. Orthogonal routing                                               */
/* ------------------------------------------------------------------ */

const SIDES = ['top', 'right', 'bottom', 'left'];
const DIR = { top: [0, -1], right: [1, 0], bottom: [0, 1], left: [-1, 0] };
const isHorizontalSide = (s) => s === 'left' || s === 'right';

function sideAnchor(r, side, offset = 0) {
  const cx = r.x + r.w / 2;
  const cy = r.y + r.h / 2;
  switch (side) {
    case 'top': return [cx + offset, r.y];
    case 'bottom': return [cx + offset, r.y + r.h];
    case 'left': return [r.x, cy + offset];
    default: return [r.x + r.w, cy + offset];
  }
}

function simplify(points) {
  const p = [];
  for (const q of points) {
    if (p.length && Math.abs(p.at(-1)[0] - q[0]) < 0.01 && Math.abs(p.at(-1)[1] - q[1]) < 0.01) continue;
    p.push(q);
  }
  for (let i = p.length - 2; i >= 1; i--) {
    const [a, b, c] = [p[i - 1], p[i], p[i + 1]];
    if ((Math.abs(a[0] - b[0]) < 0.01 && Math.abs(b[0] - c[0]) < 0.01)
      || (Math.abs(a[1] - b[1]) < 0.01 && Math.abs(b[1] - c[1]) < 0.01)) p.splice(i, 1);
  }
  return p;
}

/** A right-angled path from S on side sideS to T on side sideT. */
export function orthogonalPath(S, sideS, T, sideT, stub = 20) {
  const [dxs, dys] = DIR[sideS];
  const [dxt, dyt] = DIR[sideT];
  const S1 = [S[0] + dxs * stub, S[1] + dys * stub];
  const T1 = [T[0] + dxt * stub, T[1] + dyt * stub];
  let mid;
  if (isHorizontalSide(sideS) && isHorizontalSide(sideT)) {
    if (sideS !== sideT) {
      const facing = (sideS === 'right' && T1[0] >= S1[0]) || (sideS === 'left' && T1[0] <= S1[0]);
      if (facing) {
        const xm = (S1[0] + T1[0]) / 2;
        mid = [[xm, S[1]], [xm, T[1]]];
      } else {
        const ym = (S[1] + T[1]) / 2;
        mid = [S1, [S1[0], ym], [T1[0], ym], T1];
      }
    } else {
      const xm = sideS === 'right' ? Math.max(S1[0], T1[0]) : Math.min(S1[0], T1[0]);
      mid = [[xm, S[1]], [xm, T[1]]];
    }
  } else if (!isHorizontalSide(sideS) && !isHorizontalSide(sideT)) {
    if (sideS !== sideT) {
      const facing = (sideS === 'bottom' && T1[1] >= S1[1]) || (sideS === 'top' && T1[1] <= S1[1]);
      if (facing) {
        const ym = (S1[1] + T1[1]) / 2;
        mid = [[S[0], ym], [T[0], ym]];
      } else {
        const xm = (S[0] + T[0]) / 2;
        mid = [S1, [xm, S1[1]], [xm, T1[1]], T1];
      }
    } else {
      const ym = sideS === 'bottom' ? Math.max(S1[1], T1[1]) : Math.min(S1[1], T1[1]);
      mid = [[S[0], ym], [T[0], ym]];
    }
  } else if (isHorizontalSide(sideS)) {
    const c = [T[0], S[1]];
    const ok = (c[0] - S[0]) * dxs >= stub && (c[1] - T[1]) * dyt >= stub;
    mid = ok ? [c] : [S1, [S1[0], T1[1]], T1];
  } else {
    const c = [S[0], T[1]];
    const ok = (c[1] - S[1]) * dys >= stub && (c[0] - T[0]) * dxt >= stub;
    mid = ok ? [c] : [S1, [T1[0], S1[1]], T1];
  }
  return simplify([S, ...mid, T]);
}

const segmentsOf = (points) => points.slice(0, -1).map((p, i) => [p, points[i + 1]]);

function segHitsRect([a, b], r, margin) {
  const x1 = Math.min(a[0], b[0]);
  const x2 = Math.max(a[0], b[0]);
  const y1 = Math.min(a[1], b[1]);
  const y2 = Math.max(a[1], b[1]);
  return x2 > r.x - margin && x1 < r.x + r.w + margin && y2 > r.y - margin && y1 < r.y + r.h + margin;
}

function routeHits(points, rects, src, tgt, margin) {
  let hits = 0;
  const segs = segmentsOf(points);
  segs.forEach((s, i) => {
    for (const [id, r] of rects) {
      if (id === src || id === tgt) {
        // own boxes: only the first/last segment may touch them
        const own = (id === src && i === 0) || (id === tgt && i === segs.length - 1);
        if (!own && segHitsRect(s, r, -1)) hits++;
        // a self-loop or a line leaving into its own box
        if (own && segs.length === 1 && src === tgt) hits++;
      } else if (segHitsRect(s, r, margin)) hits++;
    }
  });
  return hits;
}

const pathLength = (points) => segmentsOf(points).reduce((s, [a, b]) => s + Math.abs(a[0] - b[0]) + Math.abs(a[1] - b[1]), 0);

/**
 * Routes all edges between boxes.
 * rects: Map id -> {x, y, w, h}; edges: [{id, source, target, label?}]
 * Steps: choose the pair of sides per edge (cheapest of the 16 combinations:
 * no boxes in the way, few bends, short); spread the edges that share a side so
 * no two lines start at the same point, ordered by where they go so they don't
 * cross at the start; move the middle segments of lines that would run on top of
 * each other into separate lanes; put each label where it covers no box or label.
 * opts.rtl routes the mirror image and mirrors it back: a drawing that was mirrored
 * for a right-to-left language gets the mirror image of the left-to-right lines.
 * opts.readingOrder (default true) places the two labels of a pair of lines there and
 * back together, in reading order, unless that covers more (a label on a label or
 * beside a line) than placing them one by one; the search turns it off, so that it
 * only decides where the labels go in the final drawing, not where the boxes go.
 */
export function routeEdges(rects, edges, opts = {}) {
  if (opts.rtl) {
    const flipped = new Map([...rects].map(([id, r]) => [id, { ...r, x: -(r.x + r.w) }]));
    return routeEdges(flipped, edges, { ...opts, rtl: false }).map((r) => mirrorRoute(r, 0));
  }
  const plain = routeOnce(rects, edges, { ...opts, readingOrder: false });
  if (opts.readingOrder === false) return plain;
  const paired = routeOnce(rects, edges, opts);
  const covered = (routes) => {
    const m = measure(routes, rects);
    return m.labelOverlaps + m.labelTouches;
  };
  return covered(paired) <= covered(plain) ? paired : plain;
}

function routeOnce(rects, edges, opts) {
  const {
    stub = 20, portGap = 16, verticalPortGap = 24, laneGap = 12, margin = 8, labelSize = () => ({ w: 100, h: 24 }), crowd = 60,
    readingOrder = true, keepClear = [],
  } = opts;
  const list = edges.filter((e) => rects.has(String(e.source)) && rects.has(String(e.target)))
    .map((e) => ({ ...e, source: String(e.source), target: String(e.target) }));

  // 1. sides. Short lines choose first; a side costs a little more for every line
  // already on it (but for the other half of a pair there and back, which belongs
  // beside it), so lines spread over the sides of a box instead of crowding one.
  const centre = (r) => [r.x + r.w / 2, r.y + r.h / 2];
  const span = (e) => {
    const a = centre(rects.get(e.source));
    const b = centre(rects.get(e.target));
    return Math.abs(a[0] - b[0]) + Math.abs(a[1] - b[1]);
  };
  const pairOf = (e) => [e.source, e.target].sort().join('|');
  const onSide = new Map();
  const crowding = (node, side, pair) => (onSide.get(`${node}|${side}`) || []).filter((p) => p !== pair).length;
  // Lines of a box in opts.keepClear (one the arrangement does not place) come last
  // and keep as far as they can from the other lines and boxes
  const clearOf = new Set(keepClear.map(String));
  const keepsClear = (e) => clearOf.has(e.source) || clearOf.has(e.target);
  const decided = [];
  const near = 40;
  const closeness = (pts, e) => {
    let c = 0;
    for (const [a, b] of segmentsOf(pts)) {
      const vertical = Math.abs(a[0] - b[0]) < 0.01;
      for (const { path, pair } of decided) {
        // lines between the same two boxes go together; the lanes keep them apart
        if (pair === pairOf(e)) continue;
        for (const [p, q] of segmentsOf(path)) {
          const pv = Math.abs(p[0] - q[0]) < 0.01;
          if (vertical === pv) {
            // parallel: how close, over how long a stretch
            const [cc, dd] = vertical ? [0, 1] : [1, 0];
            const lo = Math.max(Math.min(a[dd], b[dd]), Math.min(p[dd], q[dd]));
            const hi = Math.min(Math.max(a[dd], b[dd]), Math.max(p[dd], q[dd]));
            const d = Math.abs(a[cc] - p[cc]);
            if (hi - lo > 1 && d < near) c += (near - d) * 10;
          } else {
            const [h1, h2, v1, v2] = vertical ? [p, q, a, b] : [a, b, p, q];
            const x = v1[0];
            const y = h1[1];
            if (x > Math.min(h1[0], h2[0]) && x < Math.max(h1[0], h2[0]) && y > Math.min(v1[1], v2[1]) && y < Math.max(v1[1], v2[1])) c += 300;
          }
        }
      }
      for (const [id, r] of rects) if (id !== e.source && id !== e.target && segHitsRect([a, b], r, 30)) c += 300;
    }
    return c;
  };
  const order = (a, b) => Number(keepsClear(a)) - Number(keepsClear(b)) || span(a) - span(b) || String(a.id).localeCompare(String(b.id));
  for (const e of [...list].sort(order)) {
    const rs = rects.get(e.source);
    const rt = rects.get(e.target);
    const pair = pairOf(e);
    let best = null;
    for (const sideS of SIDES) {
      for (const sideT of SIDES) {
        if (e.source === e.target && sideS === sideT) continue;
        const pts = orthogonalPath(sideAnchor(rs, sideS), sideS, sideAnchor(rt, sideT), sideT, stub);
        const cost = 10000 * routeHits(pts, rects, e.source, e.target, margin) + 40 * (pts.length - 2) + pathLength(pts)
          + crowd * (crowding(e.source, sideS, pair) + crowding(e.target, sideT, pair)) + (keepsClear(e) ? closeness(pts, e) : 0);
        if (!best || cost < best.cost) best = { cost, sideS, sideT };
      }
    }
    e.sideS = best.sideS;
    e.sideT = best.sideT;
    decided.push({ path: orthogonalPath(sideAnchor(rs, e.sideS), e.sideS, sideAnchor(rt, e.sideT), e.sideT, stub), pair });
    for (const [node, side] of [[e.source, e.sideS], [e.target, e.sideT]]) {
      const k = `${node}|${side}`;
      if (!onSide.has(k)) onSide.set(k, []);
      onSide.get(k).push(pair);
    }
  }

  // 2. spread ports per side
  const groups = new Map();
  const add = (node, side, e, end) => {
    const k = `${node}|${side}`;
    if (!groups.has(k)) groups.set(k, []);
    groups.get(k).push({ e, end });
  };
  for (const e of list) { add(e.source, e.sideS, e, 'S'); add(e.target, e.sideT, e, 'T'); }
  for (const [k, members] of groups) {
    const [node, side] = k.split('|');
    const r = rects.get(node);
    const along = isHorizontalSide(side) ? 1 : 0; // coordinate that runs along the side
    const other = (m) => {
      const otherNode = m.end === 'S' ? m.e.target : m.e.source;
      const otherSide = m.end === 'S' ? m.e.sideT : m.e.sideS;
      return sideAnchor(rects.get(otherNode), otherSide)[along];
    };
    // the same tie-break at both ends keeps parallel lines parallel
    const tie = (m) => (m.e.source < m.e.target ? 0 : 1);
    members.sort((a, b) => other(a) - other(b) || tie(a) - tie(b) || String(a.e.id).localeCompare(String(b.e.id)));
    const length = isHorizontalSide(side) ? r.h : r.w;
    // lines leaving the top or bottom run vertically: a bit further apart, so that
    // the labels beside them have room
    const spacing = Math.min(isHorizontalSide(side) ? portGap : verticalPortGap, length / (members.length + 1));
    members.forEach((m, i) => {
      const off = (i - (members.length - 1) / 2) * spacing;
      if (m.end === 'S') m.e.S = sideAnchor(r, side, off);
      else m.e.T = sideAnchor(r, side, off);
    });
  }

  // Lines from one box to another that leave and arrive on the same sides form a
  // bundle. Its lines cross nowhere when their order clockwise round the one box is
  // the reverse of their order clockwise round the other: so the outer line at one
  // end is the outer line at the other, whether the bundle runs straight, turns a
  // corner or turns back.
  const clockwise = (side, p) => ({
    top: p[0], right: p[1], bottom: -p[0], left: -p[1],
  }[side]);
  const bundles = new Map();
  for (const e of list) {
    if (e.source === e.target) continue;
    const k = `${e.source}|${e.target}|${e.sideS}|${e.sideT}`;
    if (!bundles.has(k)) bundles.set(k, []);
    bundles.get(k).push(e);
  }
  const inBundle = new Set();
  for (const bundle of bundles.values()) {
    if (bundle.length < 2) continue;
    bundle.forEach((e) => inBundle.add(e));
    const { sideS, sideT } = bundle[0];
    const ends = bundle.map((e) => e.T).sort((a, b) => clockwise(sideT, b) - clockwise(sideT, a));
    bundle.sort((a, b) => clockwise(sideS, a.S) - clockwise(sideS, b.S)).forEach((e, n) => { e.T = ends[n]; });
  }

  // a line between two boxes that face each other and almost line up gets a
  // small jog; slide one of its ports along the side to make it straight
  const portsOn = (node, side) => groups.get(`${node}|${side}`).map((m) => (m.end === 'S' ? m.e.S : m.e.T));
  for (const e of list) {
    const opposite = (e.sideS === 'bottom' && e.sideT === 'top') || (e.sideS === 'top' && e.sideT === 'bottom')
      || (e.sideS === 'right' && e.sideT === 'left') || (e.sideS === 'left' && e.sideT === 'right');
    if (!opposite || e.source === e.target) continue;
    const c = isHorizontalSide(e.sideS) ? 1 : 0;
    const jog = e.T[c] - e.S[c];
    if (Math.abs(jog) < 0.01 || Math.abs(jog) > 3 * portGap) continue;
    const tryMove = (node, side, port, to) => {
      const r = rects.get(node);
      const lo = (c === 0 ? r.x : r.y) + 6;
      const hi = (c === 0 ? r.x + r.w : r.y + r.h) - 6;
      if (to < lo || to > hi) return false;
      if (portsOn(node, side).some((p) => p !== port && Math.abs(p[c] - to) < portGap * 0.75)) return false;
      port[c] = to;
      return true;
    };
    if (!tryMove(e.target, e.sideT, e.T, e.S[c])) tryMove(e.source, e.sideS, e.S, e.T[c]);
  }
  for (const e of list) e.points = orthogonalPath(e.S, e.sideS, e.T, e.sideT, stub);

  // 3. separate lanes
  const overlaps = (a, b) => {
    const va = Math.abs(a[0][0] - a[1][0]) < 0.01;
    const vb = Math.abs(b[0][0] - b[1][0]) < 0.01;
    if (va !== vb) return false;
    const [c, d] = va ? [0, 1] : [1, 0];
    if (Math.abs(a[0][c] - b[0][c]) >= laneGap - 0.01) return false;
    const lo = Math.max(Math.min(a[0][d], a[1][d]), Math.min(b[0][d], b[1][d]));
    const hi = Math.min(Math.max(a[0][d], a[1][d]), Math.max(b[0][d], b[1][d]));
    return hi - lo > 1;
  };
  const fixed = [];
  for (const e of list) { const s = segmentsOf(e.points); fixed.push(s[0], s.at(-1)); }
  const placed = [];
  // in a bundle, short lines first: the inner lines are the shorter ones, so they
  // keep the lanes nearest the boxes and the outer lines go round them
  const laneOrder = [...list];
  const slots = laneOrder.flatMap((e, n) => (inBundle.has(e) ? [n] : []));
  const shortFirst = slots.map((n) => laneOrder[n]).sort((a, b) => pathLength(a.points) - pathLength(b.points));
  slots.forEach((n, k) => { laneOrder[n] = shortFirst[k]; });
  for (const e of laneOrder) {
    const pts = e.points;
    for (let i = 1; i + 2 < pts.length; i++) {
      const vertical = Math.abs(pts[i][0] - pts[i + 1][0]) < 0.01;
      const c = vertical ? 0 : 1;
      const base = pts[i][c];
      const ownFirst = [pts[0], pts[1]];
      const ownLast = [pts.at(-2), pts.at(-1)];
      let bestOffset = 0;
      // in a bundle, a stretch between two that both turn the same way (a U) tries
      // the lanes outwards first, away from them, so its nested lines stay nested
      const before = Math.sign(pts[i - 1][c] - base);
      const after = Math.sign(pts[i + 2][c] - base);
      const offsets = [0];
      if (inBundle.has(e) && before && before === after) {
        for (let n = 1; n <= 8; n++) offsets.push(-n * before);
        for (let n = 1; n <= 4; n++) offsets.push(n * before);
      } else {
        for (let n = 1; n <= 4; n++) offsets.push(n, -n);
      }
      for (const off of offsets) {
        const v = base + off * laneGap;
        const seg = [[...pts[i]], [...pts[i + 1]]];
        seg[0][c] = v;
        seg[1][c] = v;
        const clash = [...placed, ...fixed].some((s) => s !== ownFirst && s !== ownLast && overlaps(seg, s));
        // nor through its own boxes: only its first and last stretch touch them
        const blocked = [...rects.entries()].some(([id, r]) => segHitsRect(seg, r, id !== e.source && id !== e.target ? margin : 2));
        if (!clash && !blocked) { bestOffset = off; break; }
      }
      pts[i][c] = base + bestOffset * laneGap;
      pts[i + 1][c] = base + bestOffset * laneGap;
      placed.push([pts[i], pts[i + 1]]);
    }
    e.points = simplify(pts);
  }

  // 4. labels
  // Of a pair of lines there and back, the label of the line that points in the
  // reading direction (to the right, or down) is read first: it comes above or to
  // the left of the other label. A right-to-left drawing is routed as its mirror
  // image, so there it comes to the right.
  const forward = (e) => {
    const [sx, sy] = centre(rects.get(e.source));
    const [tx, ty] = centre(rects.get(e.target));
    return Math.abs(tx - sx) >= Math.abs(ty - sy) ? tx > sx : ty > sy;
  };
  const readBefore = (a, b) => {
    const sameLine = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y) > 0;
    return sameLine ? a.x < b.x : a.y < b.y;
  };
  const labels = [];
  // Beside the other line of a pair there and back, a label moves away from that line,
  // up to pairGap from it, and still covers its own line: the upper label of two
  // horizontal lines goes up, the lower one down, the left one of two vertical lines
  // goes left and the right one right.
  const pairGap = 3;
  const awayFromPartner = (e, lx, ly, w, h) => {
    const partner = list.find((o) => o.source === e.target && o.target === e.source);
    if (!partner) return [lx, ly];
    for (const [a, b] of segmentsOf(partner.points)) {
      const horizontal = Math.abs(a[1] - b[1]) < 0.01;
      const vertical = Math.abs(a[0] - b[0]) < 0.01;
      if (horizontal && Math.abs(a[1] - ly) > 0.01 && Math.abs(a[1] - ly) < h
        && lx >= Math.min(a[0], b[0]) && lx <= Math.max(a[0], b[0])) {
        return [lx, ly < a[1] ? a[1] - h / 2 - pairGap : a[1] + h / 2 + pairGap];
      }
      if (vertical && Math.abs(a[0] - lx) > 0.01 && Math.abs(a[0] - lx) < w
        && ly >= Math.min(a[1], b[1]) && ly <= Math.max(a[1], b[1])) {
        // the side towards the partner line stays put, whatever the label's real width
        return lx < a[0] ? [a[0] - w / 2 - pairGap, ly, 'right'] : [a[0] + w / 2 + pairGap, ly, 'left'];
      }
    }
    return [lx, ly];
  };
  // the places along a line where its label may go, each with its cost
  const candidates = (e) => {
    const { w, h } = labelSize(e);
    const L = pathLength(e.points);
    // each place moved away from the partner line, and (costing a little more) on the line
    // itself, for when the moved label runs into something else
    return [0.5, 0.4, 0.6, 0.3, 0.7, 0.25, 0.75, 0.2, 0.8, 0.15, 0.85].flatMap((t) => {
      const on = pointAt(e.points, L * t);
      const away = awayFromPartner(e, ...on, w, h);
      return away[0] === on[0] && away[1] === on[1] ? [{ t, at: on, extra: 0 }] : [{ t, at: away, extra: 0 }, { t, at: on, extra: 8 }];
    }).map(({ t, at: [lx, ly, anchor], extra }) => {
      const box = { x: lx - w / 2, y: ly - h / 2, w, h };
      let cost = Math.abs(t - 0.5) * 10 + extra;
      for (const r of rects.values()) cost += 1000 * overlapArea(box, r, 8) / (w * h);
      for (const l of labels) cost += 500 * overlapArea(box, l, 4) / (w * h);
      // a line through the label, or within 12 px of it, makes it hard to read
      for (const o of list) {
        if (o === e) continue;
        for (const s of segmentsOf(o.points)) if (segHitsRect(s, box, 12)) cost += 20;
      }
      return {
        cost, box, lx, ly, anchor,
      };
    });
  };
  const place = (e, c) => {
    e.label = { x: c.lx, y: c.ly, w: c.box.w, h: c.box.h };
    if (c.anchor) e.label.anchor = c.anchor;
    labels.push(c.box);
  };
  const byLength = list.slice().sort((a, b) => pathLength(a.points) - pathLength(b.points));
  for (const e of byLength) {
    if (e.label) continue;
    const partner = readingOrder && list.find((o) => o !== e && o.source === e.target && o.target === e.source && !o.label);
    if (!partner) {
      place(e, candidates(e).reduce((a, b) => (b.cost < a.cost ? b : a)));
      continue;
    }
    // the two labels of a pair are placed together, in reading order
    const first = forward(e) ? e : partner;
    const second = first === e ? partner : e;
    const ca = candidates(first);
    const cb = candidates(second);
    let best = null;
    for (const a of ca) {
      for (const b of cb) {
        const cost = a.cost + b.cost + 500 * overlapArea(a.box, b.box, 4) / Math.min(a.box.w * a.box.h, b.box.w * b.box.h)
          + (readBefore(a.box, b.box) ? 0 : 15);
        if (!best || cost < best.cost) best = { cost, a, b };
      }
    }
    place(first, best.a);
    place(second, best.b);
  }
  return list.map((e) => ({
    id: e.id, source: e.source, target: e.target, title: e.title ?? e.label?.text,
    sideS: e.sideS, sideT: e.sideT, points: e.points, label: e.label, data: e,
  }));
}

function pointAt(points, dist) {
  let left = dist;
  for (const [a, b] of segmentsOf(points)) {
    const len = Math.abs(a[0] - b[0]) + Math.abs(a[1] - b[1]);
    if (left <= len) {
      const f = len ? left / len : 0;
      return [a[0] + (b[0] - a[0]) * f, a[1] + (b[1] - a[1]) * f];
    }
    left -= len;
  }
  return points.at(-1);
}

function overlapArea(a, b, margin = 0) {
  const w = Math.min(a.x + a.w, b.x + b.w + margin) - Math.max(a.x, b.x - margin);
  const h = Math.min(a.y + a.h, b.y + b.h + margin) - Math.max(a.y, b.y - margin);
  return w > 0 && h > 0 ? w * h : 0;
}

/* ------------------------------------------------------------------ */
/* 6. Measuring a drawing                                              */
/* ------------------------------------------------------------------ */

export function measure(routes, rects, { margin = 0, labelMargin = 8, lineMargin = 6 } = {}) {
  let crossings = 0;
  let overlaps = 0;
  let throughBoxes = 0;
  let bends = 0;
  let length = 0;
  let labelOverlaps = 0;
  const segs = routes.map((r) => segmentsOf(r.points));
  for (let i = 0; i < routes.length; i++) {
    bends += routes[i].points.length - 2;
    length += pathLength(routes[i].points);
    throughBoxes += routeHits(routes[i].points, rects, routes[i].source, routes[i].target, margin);
    for (let j = i + 1; j < routes.length; j++) {
      for (const a of segs[i]) {
        for (const b of segs[j]) {
          const va = Math.abs(a[0][0] - a[1][0]) < 0.01;
          const vb = Math.abs(b[0][0] - b[1][0]) < 0.01;
          if (va !== vb) {
            const [v, h] = va ? [a, b] : [b, a];
            const x = v[0][0];
            const y = h[0][1];
            const inV = y > Math.min(v[0][1], v[1][1]) + 0.5 && y < Math.max(v[0][1], v[1][1]) - 0.5;
            const inH = x > Math.min(h[0][0], h[1][0]) + 0.5 && x < Math.max(h[0][0], h[1][0]) - 0.5;
            if (inV && inH) crossings++;
          } else {
            const [c, d] = va ? [0, 1] : [1, 0];
            if (Math.abs(a[0][c] - b[0][c]) < 2) {
              const lo = Math.max(Math.min(a[0][d], a[1][d]), Math.min(b[0][d], b[1][d]));
              const hi = Math.min(Math.max(a[0][d], a[1][d]), Math.max(b[0][d], b[1][d]));
              if (hi - lo > 1) overlaps++;
            }
          }
        }
      }
    }
  }
  const boxes = routes.filter((r) => r.label).map((r) => ({ x: r.label.x - r.label.w / 2, y: r.label.y - r.label.h / 2, w: r.label.w, h: r.label.h }));
  for (let i = 0; i < boxes.length; i++) {
    for (let j = i + 1; j < boxes.length; j++) if (overlapArea(boxes[i], boxes[j]) > 0) labelOverlaps++;
    for (const r of rects.values()) if (overlapArea(boxes[i], r, labelMargin) > 0) labelOverlaps++;
  }
  // A line through a label, or within lineMargin of it, makes both hard to read. The
  // other line of a pair there and back is the exception: it runs right beside its partner.
  let labelTouches = 0;
  for (const r of routes) {
    if (!r.label) continue;
    const box = { x: r.label.x - r.label.w / 2, y: r.label.y - r.label.h / 2, w: r.label.w, h: r.label.h };
    for (let j = 0; j < routes.length; j++) {
      const o = routes[j];
      if (o === r || (o.source === r.target && o.target === r.source)) continue;
      if (segs[j].some((seg) => segHitsRect(seg, box, lineMargin))) labelTouches++;
    }
  }
  return { crossings, overlaps, throughBoxes, labelOverlaps, labelTouches, bends, length: Math.round(length) };
}

/* ------------------------------------------------------------------ */
/* 7. Local search                                                     */
/* ------------------------------------------------------------------ */

function rng(seed) {
  let a = seed >>> 0;
  return () => {
    a = (a + 0x6D2B79F5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

export const rectsFrom = (graph, positions) => new Map(graph.nodes.map((n) => [String(n.id), {
  x: positions[n.id].x, y: positions[n.id].y, w: n.width, h: n.height,
}]));

function boxCollisions(rects, gap) {
  const list = [...rects.values()];
  let c = 0;
  for (let i = 0; i < list.length; i++) for (let j = i + 1; j < list.length; j++) if (overlapArea(list[i], list[j], gap) > 0) c++;
  return c;
}

export function cost(m, collisions, area, against = 0, shape = 0, wide = 0) {
  return 1e6 * collisions + 1e4 * (m.crossings + m.overlaps + m.throughBoxes) + 8e3 * (m.labelOverlaps + (m.labelTouches ?? 0))
    + 5000 * against + 1500 * wide + 5000 * shape + 30 * m.bends + m.length + 0.002 * area;
}

/** Pairs of stages (linked there and back) that are not side by side in a row. */
function stackedPairs(pairs, rects) {
  return pairs.filter(([a, b]) => {
    const ra = rects.get(a);
    const rb = rects.get(b);
    return Math.min(ra.y + ra.h, rb.y + rb.h) - Math.max(ra.y, rb.y) <= 0;
  }).length;
}

/** Boxes beyond maxPerRow side by side: for each box, the boxes level with it. */
function tooWide(rects, maxPerRow) {
  if (!maxPerRow) return 0;
  const list = [...rects.values()];
  let excess = 0;
  for (const a of list) {
    const level = list.filter((b) => b.y < a.y + a.h && b.y + b.h > a.y).length;
    excess += Math.max(0, level - maxPerRow);
  }
  return excess;
}

/**
 * Forward edges (as found by the layering) that go against the reading order.
 * As in a text: forward is further down, or to the right without going up.
 * A line back along its row is fine for a stage that a line from above already
 * reaches: that one is read first, the other comes in from the side.
 */
function againstFlow(flow, rects, horizontal) {
  let c = 0;
  const fromAbove = new Set();
  const back = [];
  for (const [u, v] of flow) {
    const a = rects.get(u);
    const b = rects.get(v);
    const down = horizontal ? b.x >= a.x + a.w : b.y >= a.y + a.h;
    const aside = horizontal ? b.y >= a.y + a.h && b.x + b.w > a.x : b.x >= a.x + a.w && b.y + b.h > a.y;
    const level = horizontal ? b.x < a.x + a.w && b.x + b.w > a.x : b.y < a.y + a.h && b.y + b.h > a.y;
    if (down) fromAbove.add(v);
    else if (!aside) {
      if (level) back.push(v);
      else c++;
    }
  }
  return c + back.filter((v) => !fromAbove.has(v)).length;
}

/**
 * Hill climbing with a little annealing on a grid: move one box a few grid steps
 * or swap two boxes, re-route, keep the change when the drawing gets better.
 * Stops early once it reaches the crossing number with no overlaps left.
 */
export function improveLayout(graph, positions, opts = {}) {
  const {
    iterations = 4000, grid = 40, boxGap = 40, seed = 1, target = 0, routeOptions = {}, fixed = [],
    flow = [], horizontal = false, aspect = null, restarts = 4, maxPerRow = null, onProgress = null,
  } = opts;
  const random = rng(seed);
  const ids = graph.nodes.map((n) => String(n.id)).filter((id) => !fixed.includes(id));
  const snap = (v) => Math.round(v / grid) * grid;
  let cur = Object.fromEntries(Object.entries(positions).map(([id, p]) => [id, { x: snap(p.x), y: snap(p.y) }]));

  const evaluate = (pos) => {
    const rects = rectsFrom(graph, pos);
    const routes = routeEdges(rects, graph.edges, routeOptions);
    const m = measure(routes, rects);
    const xs = [...rects.values()];
    const width = Math.max(...xs.map((r) => r.x + r.w)) - Math.min(...xs.map((r) => r.x));
    const height = Math.max(...xs.map((r) => r.y + r.h)) - Math.min(...xs.map((r) => r.y));
    const against = againstFlow(flow, rects, horizontal);
    // how far the drawing's shape is from the shape of the window it is shown in
    const shape = aspect ? Math.abs(Math.log(width / height / aspect)) : 0;
    const wide = tooWide(rects, maxPerRow);
    return {
      pos, m: { ...m, against, wide }, routes, score: cost(m, boxCollisions(rects, boxGap), width * height, against, shape, wide),
    };
  };

  // overall: the best drawing of all runs so far
  let overall = null;
  const search = (start) => {
    let current = evaluate(start);
    let best = current;
    let quiet = 0;
    let behind = 0;
    for (let it = 0; it < iterations && ids.length; it++) {
      const next = Object.fromEntries(Object.entries(current.pos).map(([id, p]) => [id, { ...p }]));
      const move = random();
      const a = ids[Math.floor(random() * ids.length)];
      if (move < 0.2 && ids.length > 1) {
        // swap two boxes
        const b = ids[Math.floor(random() * ids.length)];
        [next[a], next[b]] = [next[b], next[a]];
      } else if (move < 0.35) {
        // move a box and everything after it in the reading direction: a whole branch
        const along = horizontal ? 'x' : 'y';
        const across = horizontal ? 'y' : 'x';
        const from = current.pos[a][along];
        const dAcross = (1 + Math.floor(random() * 12)) * grid * (random() < 0.5 ? -1 : 1);
        const dAlong = Math.floor(random() * 10) * grid * (random() < 0.7 ? -1 : 1);
        for (const id of ids) {
          if (current.pos[id][along] >= from) {
            next[id][across] += dAcross;
            next[id][along] += dAlong;
          }
        }
      } else {
        const step = (1 + Math.floor(random() * 3)) * grid * (random() < 0.5 ? -1 : 1);
        if (random() < 0.5) next[a].x += step; else next[a].y += step;
      }
      const cand = evaluate(next);
      const temperature = 300 * (1 - it / iterations);
      if (cand.score < current.score || random() < Math.exp((current.score - cand.score) / Math.max(temperature, 1e-9))) {
        current = cand;
      }
      if (current.score < best.score - 0.5) { best = current; quiet = 0; } else quiet++;
      if (quiet > 600 && isClean(best.m, target)) break;
      // a clean drawing exists already, and this run has not beaten it for 600 steps
      behind = overall && best.score >= overall.score ? behind + 1 : 0;
      if (behind > 600 && isClean(overall.m, target)) break;
    }
    return best;
  };
  // runs alternate: from the start again (another valley), then on from the best so far
  let best = search(cur);
  overall = best;
  onProgress?.({ positions: toOrigin(best.pos), metrics: best.m, run: 1, runs: restarts });
  for (let r = 1; r < restarts; r++) {
    const other = search(r % 2 === 1 ? cur : best.pos);
    const improved = other.score < best.score - 0.5;
    if (other.score < best.score) best = other;
    overall = best;
    onProgress?.({ positions: toOrigin(best.pos), metrics: best.m, run: r + 1, runs: restarts });
    // a restart without improvement on a clean drawing: more restarts will not help
    if (!improved && r > 1 && isClean(best.m, target)) break;
  }
  return evaluate(toOrigin(best.pos));
}

/** As good as the crossing number allows, with nothing overlapping or read backwards. */
function isClean(m, target) {
  return m.crossings <= target && !m.overlaps && !m.throughBoxes && !m.labelOverlaps && !m.labelTouches && !m.against && !m.wide;
}

/** Moves a drawing so that its top left box touches the origin. */
function toOrigin(positions) {
  const minX = Math.min(...Object.values(positions).map((p) => p.x));
  const minY = Math.min(...Object.values(positions).map((p) => p.y));
  return Object.fromEntries(Object.entries(positions).map(([id, p]) => [id, { x: p.x - minX, y: p.y - minY }]));
}

/**
 * A grid of at most maxPerRow columns: every stage gets a cell, columns and rows
 * are as wide and high as their largest box (plus room for the labels between
 * neighbours). Simulated annealing over the cells: move a stage to another cell
 * or swap two, route, and score the drawing as before. It starts from the stages
 * in reading order, wrapped into rows.
 */
export function gridLayout(graph, layered, opts = {}) {
  const {
    maxPerRow = 3, iterations = 2000, runs = 3, maxRuns = 3 * runs, seed = 1, colGap = 100, rowGap = 150, target = 0, patience = 400,
    labelSize = () => ({ w: 100, h: 24 }), routeOptions = {}, flow = layered.flow, onProgress = null, stackedPair = 1000,
    startAside = 3000,
  } = opts;
  const random = rng(seed);
  const byId = new Map(graph.nodes.map((n) => [String(n.id), n]));
  // in reading order, so the search does not depend on how the stages are numbered
  const ids = layered.layers.flat().filter((id) => byId.has(id));
  const rowsMax = Math.ceil(ids.length / maxPerRow) + 2;
  // stages linked there and back; side by side in a row, their two lines run
  // horizontally, which reads more easily and takes less room than one above the other
  const pairs = graph.edges.filter((e) => graph.edges.some((o) => o.source === e.target && o.target === e.source))
    .map((e) => [String(e.source), String(e.target)]).filter(([a, b]) => a < b);
  const labelBetween = new Map();
  for (const e of graph.edges) {
    const k = [String(e.source), String(e.target)].sort().join('|');
    labelBetween.set(k, Math.max(labelBetween.get(k) ?? 0, labelSize(e).w));
  }

  const positionsOf = (cells) => {
    const rowsUsed = [...new Set([...cells.values()].map((c) => c.r))].sort((a, b) => a - b);
    const colsUsed = [...new Set([...cells.values()].map((c) => c.c))].sort((a, b) => a - b);
    const width = new Map(colsUsed.map((c) => [c, 0]));
    const height = new Map(rowsUsed.map((r) => [r, 0]));
    for (const [id, c] of cells) {
      width.set(c.c, Math.max(width.get(c.c), byId.get(id).width));
      height.set(c.r, Math.max(height.get(c.r), byId.get(id).height));
    }
    // a gap between two columns fits the labels of lines between neighbours in a row
    const gapAfter = new Map(colsUsed.map((c) => [c, colGap]));
    for (const [a, ca] of cells) {
      for (const [b, cb] of cells) {
        if (ca.r !== cb.r || cb.c <= ca.c) continue;
        const next = colsUsed[colsUsed.indexOf(ca.c) + 1];
        if (cb.c !== next) continue;
        const w = labelBetween.get([a, b].sort().join('|'));
        if (w) gapAfter.set(ca.c, Math.max(gapAfter.get(ca.c), w + 40));
      }
    }
    const colX = new Map();
    let x = 0;
    for (const c of colsUsed) { colX.set(c, x); x += width.get(c) + gapAfter.get(c); }
    const rowY = new Map();
    let y = 0;
    for (const r of rowsUsed) { rowY.set(r, y); y += height.get(r) + rowGap; }
    const pos = {};
    for (const [id, c] of cells) {
      const n = byId.get(id);
      pos[id] = {
        x: colX.get(c.c) + (width.get(c.c) - n.width) / 2,
        y: rowY.get(c.r) + (height.get(c.r) - n.height) / 2,
      };
    }
    return pos;
  };

  // the search meets the same arrangement again and again: remember each score.
  // Empty rows and columns take no room, so arrangements that differ only in
  // those share a key.
  const seen = new Map();
  const keyOf = (cells) => {
    const rank = (values) => new Map([...new Set(values)].sort((a, b) => a - b).map((v, i) => [v, i]));
    const rows = rank([...cells.values()].map((c) => c.r));
    const cols = rank([...cells.values()].map((c) => c.c));
    return ids.map((id) => `${rows.get(cells.get(id).r)},${cols.get(cells.get(id).c)}`).join(' ');
  };
  const evaluate = (cells) => {
    const key = keyOf(cells);
    const known = seen.get(key);
    if (known) return { ...known, cells };
    const result = measureCells(cells);
    seen.set(key, result);
    return result;
  };
  const measureCells = (cells) => {
    const pos = positionsOf(cells);
    const rects = rectsFrom(graph, pos);
    const routes = routeEdges(rects, graph.edges, routeOptions);
    const m = measure(routes, rects);
    const xs = [...rects.values()];
    const width = Math.max(...xs.map((r) => r.x + r.w));
    const height = Math.max(...xs.map((r) => r.y + r.h));
    const against = againstFlow(flow, rects, false);
    const stacked = stackedPairs(pairs, rects);
    // the first stage starts the drawing, at the top left (for a left-to-right reader)
    const first = ids.length ? rects.get(ids[0]) : null;
    const aside = first ? Number(xs.some((r) => r.y + r.h <= first.y)) + Number(xs.some((r) => r.x + r.w <= first.x)) : 0;
    return {
      cells, pos, routes, m: { ...m, against, wide: 0 },
      score: cost(m, 0, width * height, against) + stackedPair * stacked + startAside * aside,
    };
  };

  // start: reading order, wrapped
  const start = new Map();
  layered.layers.flat().forEach((id, i) => start.set(id, { r: Math.floor(i / maxPerRow), c: i % maxPerRow }));
  let best = evaluate(start);
  // independent runs from the same start: annealing can end in different valleys.
  // Without a clean drawing after runs, more runs follow, up to maxRuns.
  for (let run = 0; run < runs || (run < maxRuns && !isClean(best.m, target)); run++) {
    const before = best.score;
    let current = evaluate(start);
    let runBest = current.score;
    let stale = 0;
    for (let it = 0; it < iterations; it++) {
      // stop early once the drawing is as good as the crossing number allows
      // and this run has found nothing better for a while
      if (current.score < runBest) { runBest = current.score; stale = 0; } else stale++;
      if (stale > patience && isClean(best.m, target)) break;
      const cells = new Map([...current.cells].map(([id, c]) => [id, { ...c }]));
      const a = ids[Math.floor(random() * ids.length)];
      const to = { r: Math.floor(random() * rowsMax), c: Math.floor(random() * maxPerRow) };
      const other = [...cells].find(([, c]) => c.r === to.r && c.c === to.c);
      if (other) cells.set(other[0], { ...cells.get(a) });
      cells.set(a, to);
      const cand = evaluate(cells);
      const temperature = 3000 * (1 - it / iterations) + 1;
      if (cand.score < current.score || random() < Math.exp((current.score - cand.score) / temperature)) current = cand;
      if (current.score < best.score) best = current;
    }
    // then descend to the bottom of the valley: try every move of a stage to
    // another cell (a swap when that cell is taken), take the best, repeat
    current = descend(current);
    if (current.score < best.score) best = current;
    onProgress?.({
      positions: best.pos, metrics: best.m, score: best.score, run: run + 1, runs: Math.max(runs, run + 1),
    });
    // a whole run without improvement on a clean drawing: more runs will not help
    if (best.score >= before && run > 0 && isClean(best.m, target)) break;
  }
  best = descend(best);
  // a mirror image has the same crossings; read from the left when the first
  // stage ended up right of the middle and the mirror is (nearly) as good
  const usedCols = [...best.cells.values()].map((c) => c.c);
  const lo = Math.min(...usedCols);
  const hi = Math.max(...usedCols);
  if (ids.length && best.cells.get(ids[0]).c - lo > hi - best.cells.get(ids[0]).c) {
    const mirrored = evaluate(new Map([...best.cells].map(([id, c]) => [id, { r: c.r, c: lo + hi - c.c }])));
    if (mirrored.score <= best.score * 1.05) best = mirrored;
  }
  // and let the first stage start its row: move it to the left (a swap when the
  // cell is taken), or shift its whole row to the left, when that costs (nearly) nothing
  if (ids.length) {
    const first = best.cells.get(ids[0]);
    const copy = () => new Map([...best.cells].map(([id, cell]) => [id, { ...cell }]));
    const candidates = [];
    for (let c = lo; c < first.c; c++) {
      const cells = copy();
      const other = [...cells].find(([, cell]) => cell.r === first.r && cell.c === c);
      if (other) cells.set(other[0], { ...first });
      cells.set(ids[0], { r: first.r, c });
      candidates.push(cells);
      const shifted = copy();
      const row = [...shifted.values()].filter((cell) => cell.r === first.r);
      if (row.every((cell) => cell.c - (first.c - c) >= lo)) {
        row.forEach((cell) => { cell.c -= first.c - c; });
        candidates.push(shifted);
      }
    }
    let left = null;
    for (const cells of candidates) {
      const cand = evaluate(cells);
      if (cand.m.crossings <= best.m.crossings && cand.score <= best.score * 1.05 && (!left || cand.score < left.score)) left = cand;
    }
    if (left) best = left;
  }

  function descend(from) {
    let here = from;
    for (;;) {
      let next = here;
      for (const a of ids) {
        for (let r = 0; r < rowsMax; r++) {
          for (let c = 0; c < maxPerRow; c++) {
            const was = here.cells.get(a);
            if (was.r === r && was.c === c) continue;
            const cells = new Map([...here.cells].map(([id, cell]) => [id, { ...cell }]));
            const other = [...cells].find(([, cell]) => cell.r === r && cell.c === c);
            if (other) cells.set(other[0], { ...was });
            cells.set(a, { r, c });
            const cand = evaluate(cells);
            if (cand.score < next.score) next = cand;
          }
        }
      }
      if (next === here) return here;
      here = next;
    }
  }
  return {
    ...layered, positions: best.pos, routes: best.routes, metrics: best.m, cells: Object.fromEntries(best.cells), score: best.score,
  };
}

/* ------------------------------------------------------------------ */
/* 8. Everything together                                              */
/* ------------------------------------------------------------------ */

/**
 * The whole pipeline. opts.layered, opts.route, opts.improve and opts.grid go to the
 * steps of the same name; opts.onProgress({ positions, metrics, run, runs }) is called
 * with the best drawing so far after every run of the search. opts.rtl gives the
 * mirror image, for a right-to-left language (the progress drawings stay left to right).
 */
export function layoutGraph(graph, opts = {}) {
  const result = layoutGraphLtr(graph, opts);
  return opts.rtl ? mirrorResult(graph, result) : result;
}

/** A route mirrored in the vertical line x = sum / 2. */
const mirrorRoute = (r, sum) => {
  const flip = { left: 'right', right: 'left' };
  return {
    ...r,
    sideS: flip[r.sideS] || r.sideS,
    sideT: flip[r.sideT] || r.sideT,
    points: r.points.map(([x, y]) => [sum - x, y]),
    label: r.label && { ...r.label, x: sum - r.label.x, ...(r.label.anchor && { anchor: flip[r.label.anchor] }) },
  };
};

/**
 * The drawing for a right-to-left language: the mirror image, so it starts on the
 * right. Boxes, lines and labels are mirrored together, so every measure stays the
 * same; routeEdges with rtl draws the same lines again for these positions.
 */
function mirrorResult(graph, result) {
  const rects = rectsFrom(graph, result.positions);
  const all = [...rects.values()];
  const sum = Math.min(...all.map((r) => r.x)) + Math.max(...all.map((r) => r.x + r.w));
  const positions = {};
  for (const [id, r] of rects) positions[id] = { x: sum - (r.x + r.w), y: r.y };
  return { ...result, positions, routes: (result.routes || []).map((r) => mirrorRoute(r, sum)) };
}

function layoutGraphLtr(graph, opts) {
  const result = searchLayout(graph, { ...opts, route: { ...opts.route, readingOrder: false } });
  // the final drawing: the labels of pairs of lines there and back in reading order
  const rects = rectsFrom(graph, result.positions);
  const routes = routeEdges(rects, graph.edges, opts.route);
  return { ...result, routes, metrics: { ...result.metrics, ...measure(routes, rects) } };
}

function searchLayout(graph, opts) {
  const cr = crossingNumber(graph, opts.crossing);
  const maxPerRow = opts.layered?.maxPerRow;
  const layers = layeredLayout(graph, opts.layered);
  const layered = maxPerRow ? wrappedLayout(graph, layers, { labelSize: opts.route?.labelSize, ...opts.layered }) : layers;
  const rects0 = rectsFrom(graph, layered.positions);
  const routes0 = routeEdges(rects0, graph.edges, opts.route);
  const before = measure(routes0, rects0);
  const target = cr.crossingNumber ?? cr.lowerBound;
  if (maxPerRow) {
    // the search follows a random path and can end in different valleys: a few
    // searches with different seeds, and the best of them. The progress shows only
    // drawings better than the one shown before.
    let grid = null;
    let shown = Infinity;
    let reports = 0;
    const onProgress = opts.onProgress && ((p) => {
      if (p.score >= shown) return;
      shown = p.score;
      reports += 1;
      opts.onProgress({ ...p, run: reports, runs: reports });
    });
    const { seeds = 3 } = opts.grid ?? {};
    for (let i = 0; i < seeds; i++) {
      const found = gridLayout(graph, layered, {
        ...opts.grid, seed: (opts.grid?.seed ?? 1) + i, maxPerRow, target, labelSize: opts.route?.labelSize, routeOptions: opts.route, onProgress,
      });
      if (!grid || found.score < grid.score) grid = found;
    }
    return {
      crossingNumber: cr,
      layered: { ...layered, metrics: before, routes: routes0 },
      positions: grid.positions,
      routes: grid.routes,
      metrics: grid.metrics,
      cells: grid.cells,
    };
  }
  const improved = improveLayout(graph, layered.positions, {
    ...opts.improve, target, routeOptions: opts.route, flow: layered.flow, horizontal: opts.layered?.horizontal, maxPerRow,
    onProgress: opts.onProgress,
  });
  return {
    crossingNumber: cr,
    layered: { ...layered, metrics: before, routes: routes0 },
    positions: improved.pos,
    routes: improved.routes,
    metrics: improved.m,
  };
}

/* ------------------------------------------------------------------ */
/* 9. Picture                                                          */
/* ------------------------------------------------------------------ */

export function roundedPath(points, radius = 8) {
  let d = `M${points[0][0]} ${points[0][1]}`;
  for (let i = 1; i < points.length - 1; i++) {
    const [p, q, r] = [points[i - 1], points[i], points[i + 1]];
    const l1 = Math.abs(q[0] - p[0]) + Math.abs(q[1] - p[1]);
    const l2 = Math.abs(r[0] - q[0]) + Math.abs(r[1] - q[1]);
    const rad = Math.min(radius, l1 / 2, l2 / 2);
    const a = [q[0] - Math.sign(q[0] - p[0]) * rad, q[1] - Math.sign(q[1] - p[1]) * rad];
    const b = [q[0] + Math.sign(r[0] - q[0]) * rad, q[1] + Math.sign(r[1] - q[1]) * rad];
    d += ` L${a[0]} ${a[1]} Q${q[0]} ${q[1]} ${b[0]} ${b[1]}`;
  }
  const last = points.at(-1);
  return `${d} L${last[0]} ${last[1]}`;
}
