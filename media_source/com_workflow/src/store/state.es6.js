/**
 * Reactive base state for the workflow graph
 * Includes workflow ID, workflow, stages, loading, transitions, history, and canvas viewport
 */
export default {
  workflowId: null,
  workflow: null,
  stages: [],
  // true when none of the stages has a stored position yet: the editor arranges them
  unarranged: false,
  transitions: [],
  loading: false,
  error: null,
  canvas: {
    zoom: null,
    panX: null,
    panY: null,
  },
};
