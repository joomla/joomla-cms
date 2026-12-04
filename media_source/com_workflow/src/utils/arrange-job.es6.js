/**
 * The "Arrange Stages" job, shared by the layout worker and by the editor itself
 * (which runs it on the page when no worker can be started).
 *
 * A job is plain data, so it can be posted to a worker:
 *   { nodes: [{ id, width, height }], edges: [{ id, source, target, title }], roots: [id], perRow, rtl }
 */
import { layoutGraph } from './untangle.es6.js';

/**
 * The space a transition's label takes, as CustomEdge draws it.
 *
 * @param {{ title?: string }} edge
 * @returns {{ w: number, h: number }}
 */
export const labelSize = (edge) => ({
  w: Math.min(String(edge.title || '').length * 7 + 60, 310),
  h: 30,
});

/**
 * The version of the layout algorithm. Raise it when a change to untangle.es6.js or to
 * the options below gives other drawings: arrangements stored for older versions are
 * then no longer used.
 */
export const LAYOUT_VERSION = 3;

/**
 * The job as one canonical string: the same graph, sizes, stages per row and direction always
 * give the same string, whatever the order of the stages and transitions. The server
 * stores arranged layouts under a hash of it.
 *
 * @param {object} job
 * @returns {string}
 */
export function jobKey(job) {
  const byId = (a, b) => String(a[0]).localeCompare(String(b[0]), 'en', { numeric: true });
  return JSON.stringify({
    v: LAYOUT_VERSION,
    perRow: job.perRow,
    rtl: Boolean(job.rtl),
    roots: [...(job.roots || [])].map(String).sort(),
    nodes: job.nodes.map((n) => [String(n.id), Math.round(n.width), Math.round(n.height)]).sort(byId),
    edges: job.edges.map((e) => [String(e.id), String(e.source), String(e.target), String(e.title || '')]).sort(byId),
  });
}

/**
 * Arrange the stages with as few crossings as possible, in reading order:
 * one column (perRow 1), or a grid of at most perRow columns. The first stage is on the
 * left, or on the right for a right-to-left language (rtl).
 *
 * @param {object}   job
 * @param {function} [onProgress]  receives { positions, metrics, run, runs } after every run
 * @returns {{ positions: object, metrics: object }}
 */
export function arrangeLayout(job, onProgress) {
  const result = layoutGraph({ nodes: job.nodes, edges: job.edges }, {
    layered: {
      roots: job.roots || [], rankSep: 160, nodeSep: 100, maxPerRow: job.perRow > 1 ? job.perRow : undefined,
    },
    route: { labelSize },
    improve: { grid: 20, iterations: 3000 },
    rtl: Boolean(job.rtl),
    onProgress,
  });
  return { positions: result.positions, metrics: result.metrics };
}
