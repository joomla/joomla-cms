<template>
  <div
    class="w-100 h-100 position-relative"
    role="application"
    aria-label="Workflow Graph"
  >
    <VueFlow
      v-if="!loading && !error"
      class="workflow-canvas"
      max-zoom="2.5"
      min-zoom=".3"
      :edges="styledEdges"
      :nodes="positionedNodes"
      :node-types="nodeTypes"
      :edge-types="edgeTypes"
      :nodes-connectable="workflow?.canCreate"
      :elements-selectable="true"
      :snap-to-grid="true"
      :snap-grid="[40, 40]"
      :disable-keyboard-a11y="true"
      role="application"
      :aria-label="translate('COM_WORKFLOW_GRAPH_CANVAS_LABEL')"
      @connect="handleConnect"
      @pane-click="clearSelection"
      @edge-click="selectEdge"
      @node-drag-stop="handleNodeDragStop"
    >
      <Background
        pattern-color="var(--body-color)"
        :gap="16"
        :aria-label="translate('COM_WORKFLOW_GRAPH_BACKGROUND')"
        :title="translate('COM_WORKFLOW_GRAPH_BACKGROUND')"
      />

      <!-- Controls Section -->
      <section
        id="workflow-controls"
        aria-label="Canvas Controls"
        class="workflow-controls-section"
      >
        <span class="visually-hidden">{{ translate('COM_WORKFLOW_GRAPH_CONTROLS') }}</span>

        <!-- Minimap Toggle -->
        <button
          id="toggle-minimap"
          class="toolbar-button custom-controls-button position-absolute z-20 ps-2 pe-2"
          tabindex="0"
          :style="showMiniMap ? 'bottom: 130px; left: 175px;' : 'bottom: 10px; left: 10px;'"
          :title="showMiniMap ? translate('COM_WORKFLOW_GRAPH_MINIMAP_HIDE') : translate('COM_WORKFLOW_GRAPH_MINIMAP_SHOW')"
          :aria-pressed="showMiniMap ? 'true' : 'false'"
          @click="showMiniMap = !showMiniMap"
        >
          <span
            v-if="showMiniMap"
            class="fa fa-close"
            aria-hidden="true"
          />
          <span
            v-else
            class="icon icon-expand-2"
            aria-hidden="true"
          />
          <span class="visually-hidden">
            {{ showMiniMap ? translate('COM_WORKFLOW_GRAPH_MINIMAP_HIDE') : translate('COM_WORKFLOW_GRAPH_MINIMAP_SHOW') }}
          </span>
        </button>

        <MiniMap
          v-if="showMiniMap"
          class="z-10"
          position="bottom-left"
          pannable
          zoomable
          :aria-label="translate('COM_WORKFLOW_GRAPH_MINIMAP_LABEL')"
          :node-color="(node) => node.data?.stage?.color || '#0d6efd'"
          :mask-color="'rgba(255, 255, 255, .6)'"
        />

        <CustomControls
          :aria-label="translate('COM_WORKFLOW_GRAPH_CONTROLS')"
        />

        <Panel
          v-if="stages.length > 1"
          position="top-right"
          class="arrange-panel d-flex align-items-center gap-2 p-2"
        >
          <div
            class="per-row-field d-flex align-items-center gap-2"
            @mouseenter="perRowTip = true"
            @mouseleave="perRowTip = false"
            @focusin="perRowTip = true"
            @focusout="perRowTip = false"
            @keydown.esc="perRowTip = false"
          >
            <div
              id="workflow-stages-per-row-tip"
              role="tooltip"
              class="per-row-tip"
              :class="{ show: perRowTip }"
            >
              {{ translate('COM_WORKFLOW_GRAPH_STAGES_PER_ROW_DESC') }}
            </div>
            <label
              for="workflow-stages-per-row"
              class="text-nowrap"
            >{{ translate('COM_WORKFLOW_GRAPH_STAGES_PER_ROW') }}</label>
            <select
              id="workflow-stages-per-row"
              v-model.number="stagesPerRow"
              class="form-select form-select-sm w-auto"
              aria-describedby="workflow-stages-per-row-tip"
              :disabled="arranging"
            >
              <option
                v-for="n in [1, 2, 3, 4, 5, 6]"
                :key="n"
                :value="n"
              >
                {{ n }}
              </option>
            </select>
          </div>
          <button
            type="button"
            class="toolbar-button btn btn-secondary btn-sm d-flex align-items-center gap-1 text-nowrap"
            :disabled="arranging"
            :aria-busy="arranging ? 'true' : 'false'"
            @click="arrangeStages()"
          >
            <span
              v-if="arranging"
              class="spinner-border spinner-border-sm"
              aria-hidden="true"
            />
            <span
              v-else
              class="icon icon-sitemap"
              aria-hidden="true"
            />
            {{ arranging ? translate('COM_WORKFLOW_GRAPH_ARRANGING') : translate('COM_WORKFLOW_GRAPH_ARRANGE_STAGES') }}
          </button>
          <button
            v-if="cancellable"
            type="button"
            class="toolbar-button btn btn-outline-secondary btn-sm text-nowrap"
            @click="cancelArrangeStages"
          >
            {{ translate('COM_WORKFLOW_GRAPH_ARRANGE_CANCEL') }}
          </button>
        </Panel>

        <ControlsPanel
          v-if="workflow?.canCreate"
          class="canvas-controls-panel"
          @add-stage="addStage"
          @add-transition="addTransition"
        />
      </section>

      <!-- Workflow Content Sections -->
      <section
        id="workflow-stages"
        class="visually-hidden"
      >
        <span>({{ positionedNodes.length }} {{ positionedNodes.length === 1 ? translate('COM_WORKFLOW_GRAPH_STAGE') : translate('COM_WORKFLOW_GRAPH_STAGES') }})</span>
        <ul>
          <li
            v-for="node in positionedNodes"
            :id="`stage-list-${node.id}`"
            :key="`stage-${node.id}`"
          >
            {{ sprintf('COM_WORKFLOW_GRAPH_STAGE_REF', node.data.stage?.title) }} -
            {{ node.data.stage.published ? sprintf('COM_WORKFLOW_GRAPH_STAGE_STATUS_ENABLED', node.data.stage?.title) : sprintf('COM_WORKFLOW_GRAPH_STAGE_STATUS_DISABLED', node.data.stage?.title) }}.
            <span v-if="node.data.stage.default">({{ translate('COM_WORKFLOW_GRAPH_STAGE_DEFAULT') }})</span>
            {{ node.data.stage?.description ? sprintf('COM_WORKFLOW_GRAPH_STAGE_DESCRIPTION', node.data.stage?.description) : '' }}
          </li>
        </ul>
      </section>

      <section
        id="workflow-transitions"
        class="visually-hidden"
      >
        <span>({{ styledEdges.length }} {{ styledEdges.length === 1 ? translate('COM_WORKFLOW_GRAPH_TRANSITION') : translate('COM_WORKFLOW_GRAPH_TRANSITIONS') }})</span>
        <ul>
          <li
            v-for="edge in styledEdges"
            :id="`transition-list-${edge.id}`"
            :key="`transition-${edge.id}`"
          >
            {{ sprintf('COM_WORKFLOW_GRAPH_TRANSITION_REF', edge.data.title, stages.find((s) => s.id === parseInt(edge.source, 10))?.title || translate('COM_WORKFLOW_GRAPH_FROM_ANY'), stages.find((s) => s.id === parseInt(edge.target, 10))?.title) }}
            {{ edge.data.published ? sprintf('COM_WORKFLOW_GRAPH_TRANSITION_STATUS_ENABLED', edge.data.title) : sprintf('COM_WORKFLOW_GRAPH_TRANSITION_STATUS_DISABLED', edge.data.title) }}
          </li>
        </ul>
      </section>
    </VueFlow>

    <!-- Loading State -->
    <div
      v-if="loading"
      class="d-flex justify-content-center align-items-center h-100"
      role="status"
      aria-live="polite"
    >
      <div
        class="spinner-border"
        role="status"
      >
        <span class="visually-hidden">{{ translate('COM_WORKFLOW_GRAPH_LOADING') }}</span>
      </div>
      <span class="ms-2">{{ translate('COM_WORKFLOW_GRAPH_LOADING') }}</span>
    </div>

    <!-- Accessibility Live Region -->
    <div
      ref="liveRegion"
      aria-live="polite"
      role="status"
      class="visually-hidden"
      aria-atomic="true"
    />
  </div>
</template>

<script>
import {
  ref, computed, onMounted, onUnmounted, watch, provide, nextTick,
} from 'vue';
import { useStore } from 'vuex';
import JoomlaDialog from 'joomla.dialog';
import { VueFlow, Panel, useVueFlow } from '@vue-flow/core';
import { Background } from '@vue-flow/background';
import { MiniMap } from '@vue-flow/minimap';
import stageNode from '../nodes/StageNode.vue';
import CustomEdge from '../edges/CustomEdge.vue';
import CustomControls from './CustomControls.vue';
import ControlsPanel from './ControlsPanel.vue';
import { announce, setupDialogFocusHandlers } from '../../utils/focus-utils.es6.js';
import { generatePositionedNodes, createSpecialNode } from '../../utils/positioning.es6.js';
import { generateStyledEdges } from '../../utils/edges.es6.js';
import { routeEdges } from '../../utils/untangle.es6.js';
import { labelSize, arrangeLayout, jobKey } from '../../utils/arrange-job.es6.js';
import workflowGraphApi from '../../app/WorkflowGraphApi.es6.js';
import { setupGlobalShortcuts } from '../../utils/keyboard-manager.es6.js';
import { debounce } from '../../utils/utils.es6';
import AccessibilityFixer from '../../utils/accessibility-fixer.es6.js';
import notifications from '../../plugins/Notifications.es6.js';

export default {
  name: 'WorkflowCanvas',
  components: {
    VueFlow,
    Panel,
    Background,
    MiniMap,
    CustomControls,
    ControlsPanel,
  },
  props: {
    nodeTypes: {
      type: Object,
      default: () => ({ stage: stageNode }),
    },
    edgeTypes: {
      type: Object,
      default: () => ({ custom: CustomEdge }),
    },
    saveStatus: { type: Object, required: true },
    setSaveStatus: { type: Function, required: true },
  },
  setup(props, { emit }) {
    const store = useStore();
    const {
      fitView, zoomIn, zoomOut, viewport, setViewport, onViewportChange, getNodes,
    } = useVueFlow();

    const isTransitionMode = ref(false);
    const selectedStage = ref(null);
    const selectedTransition = ref(null);
    const liveRegion = ref(null);
    const saveStatus = ref('upToDate');
    const currentFocusMode = ref('links');
    const previouslyFocusedElement = ref(null);
    const accessibilityFixer = ref(null);

    const showMiniMap = ref(true);
    const workflow = computed(() => store.getters.workflow || {});
    const stages = computed(() => store.getters.stages || []);
    const transitions = computed(() => store.getters.transitions || []);
    const loading = computed(() => store.getters.loading);
    const error = computed(() => store.getters.error);
    const workflowId = computed(() => store.getters.workflowId);

    function translate(key) {
      return Joomla.Text._(key);
    }

    function sprintf(key, ...args) {
      const base = Joomla.Text._(key);
      let i = 0;
      return base.replace(/%((%)|s|d)/g, (m) => {
        let val = args[i];

        if (m === '%d') {
          val = parseFloat(val);
          if (Number.isNaN(val)) {
            val = 0;
          }
        }
        i += 1;
        return val;
      });
    }

    function openModal(type, id = null, params = {}) {
      previouslyFocusedElement.value = document.activeElement;
      const extension = Joomla.getOptions('com_workflow', {})?.extension || '';
      const baseUrl = `index.php?option=com_workflow&view=${type}&workflow_id=${workflowId.value}&extension=${extension}&layout=modal&tmpl=component`;
      const baseUrlwithId = id ? `${baseUrl}&id=${id}` : baseUrl;
      const extraQuery = Object.entries(params)
        .map(([key, val]) => `${encodeURIComponent(key)}=${encodeURIComponent(val)}`)
        .join('&');
      const src = extraQuery
        ? `${baseUrlwithId}&${extraQuery}`
        : baseUrlwithId;

      const textHeader = id
        ? translate(`COM_WORKFLOW_GRAPH_EDIT_${type.toUpperCase()}`)
        : translate(`COM_WORKFLOW_GRAPH_ADD_${type.toUpperCase()}`);

      const dialog = new JoomlaDialog({
        popupType: 'iframe',
        textHeader,
        src,
      });

      const msgListener = (message) => {
        try {
          if (message.source === (dialog.getBodyContent().contentWindow || window)) {
            const type = message.data && message.data.messageType;
            if (type === 'joomla:content-select') {
              dialog.close();
            }
          }
        } catch (e) {
          // Ignore cross-origin errors
        }
      };
      window.addEventListener('message', msgListener);

      dialog.addEventListener('joomla-dialog:close', () => {
        window.removeEventListener('message', msgListener);
        dialog.destroy();
      });

      dialog.show();
      setupDialogFocusHandlers(previouslyFocusedElement, store);
    }

    function canEdit(id, type = 'stage') {
      if (type === 'stage') {
        const stage = stages.value.find((s) => s.id === parseInt(id, 10));
        return stage?.permissions?.edit;
      }
      if (type === 'transition') {
        const transition = transitions.value.find((t) => t.id === parseInt(id, 10));
        return transition?.permissions?.edit;
      }
      return false;
    }

    function canDelete(id, type = 'stage') {
      if (type === 'stage') {
        const stage = stages.value.find((s) => s.id === parseInt(id, 10));
        return stage?.permissions?.delete;
      }
      if (type === 'transition') {
        const transition = transitions.value.find((t) => t.id === parseInt(id, 10));
        return transition?.permissions?.delete;
      }
      return false;
    }

    function selectStage(id) {
      isTransitionMode.value = false;
      selectedStage.value = parseInt(id, 10);
      selectedTransition.value = null;
      announce(liveRegion.value, sprintf('COM_WORKFLOW_GRAPH_STAGE_SELECTED', stages?.value?.find((s) => s.id === parseInt(id, 10))?.title || id));
    }

    function selectTransition(id) {
      isTransitionMode.value = true;
      selectedTransition.value = parseInt(id, 10);
      selectedStage.value = null;
      announce(liveRegion.value, sprintf('COM_WORKFLOW_GRAPH_TRANSITION_SELECTED', transitions?.value?.find((t) => t.id === parseInt(id, 10))?.title || id));
    }

    function editStage(id) {
      if (!canEdit(id, 'stage')) {
        return;
      }
      openModal('stage', id);
    }

    function editTransition(id) {
      if (!canEdit(id, 'transition')) {
        return;
      }
      openModal('transition', id);
    }

    function clearSelection() {
      selectedStage.value = null;
      selectedTransition.value = null;
      isTransitionMode.value = false;
      announce(liveRegion.value, translate('COM_WORKFLOW_GRAPH_SELECTION_CLEARED'));
    }

    function deleteStage(id) {
      if (!canDelete(id, 'stage')) {
        return;
      }
      store.dispatch('deleteStage', { id, workflowId: workflowId.value });
      selectedStage.value = null;
    }

    function deleteTransition(id) {
      if (!canDelete(id, 'transition')) {
        return;
      }
      store.dispatch('deleteTransition', { id, workflowId: workflowId.value });
      selectedTransition.value = null;
    }

    function handleDeleteConfirm(type, id) {
      if (type === 'stage') deleteStage(id.toString());
      else deleteTransition(id.toString());
    }

    function showDeleteModal(type, id) {
      if ((!canDelete(id, 'stage') && type === 'stage') || (!canDelete(id, 'transition') && type === 'transition')) {
        return;
      }
      const title = translate(type === 'stage'
        ? 'COM_WORKFLOW_GRAPH_TRASH_STAGE'
        : 'COM_WORKFLOW_GRAPH_TRASH_TRANSITION');

      const message = translate(type === 'stage'
        ? sprintf('COM_WORKFLOW_GRAPH_TRASH_STAGE_CONFIRM', stages?.value?.find((s) => s.id === parseInt(id, 10))?.title || id)
        : sprintf('COM_WORKFLOW_GRAPH_TRASH_TRANSITION_CONFIRM', transitions?.value?.find((t) => t.id === parseInt(id, 10))?.title || id));

      JoomlaDialog.confirm(message, title).then((result) => {
        if (result) {
          handleDeleteConfirm(type, id);
        }
      });
    }

    function addStage() {
      if (!workflow?.value?.canCreate) {
        return;
      }
      openModal('stage');
      announce(liveRegion.value, translate('COM_WORKFLOW_GRAPH_ADD_STAGE_DIALOG_OPENED'));
    }

    function addTransition() {
      if (!workflow?.value?.canCreate) {
        return;
      }
      openModal('transition');
      announce(liveRegion.value, translate('COM_WORKFLOW_GRAPH_ADD_TRANSITION_DIALOG_OPENED'));
    }

    function handleConnect({ source, target }) {
      if (!workflow?.value?.canCreate) {
        return;
      }
      if (source && target) {
        openModal('transition', null, { from_stage_id: source, to_stage_id: target });
        announce(liveRegion.value, sprintf('COM_WORKFLOW_GRAPH_CREATING_TRANSITION', (stages?.value?.find((s) => s.id === parseInt(source, 10))?.title || source), (stages?.value?.find((s) => s.id === parseInt(target, 10))?.title || target)));
      }
    }

    function selectEdge({ edge }) {
      selectTransition(edge?.id);
    }

    function updateSaveMessage() {
      const el = document.getElementById('save-status');
      if (!el) return;
      if (saveStatus.value === 'unsaved') {
        el.classList.add('text-warning');
        el.textContent = translate('COM_WORKFLOW_GRAPH_UNSAVED_CHANGES');
      } else {
        el.classList.remove('text-warning');
        el.textContent = translate('COM_WORKFLOW_GRAPH_UP_TO_DATE');
      }
    }

    const saveNodePosition = debounce(async () => {
      const response = await store.dispatch('updateStagePositionAjax');
      if (response) {
        saveStatus.value = 'upToDate';
        updateSaveMessage();
        announce(liveRegion.value, translate('COM_WORKFLOW_GRAPH_STAGE_POSITIONS_UPDATED'));
      } else {
        notifications.error(translate('COM_WORKFLOW_GRAPH_ERROR_FAILED_TO_UPDATE_STAGE_POSITIONS'));
      }
    }, 3000);

    async function handleNodeDragStop({ node }) {
      if (!node || !node.id || node.id === 'from_any') return;
      const position = store.getters.stages.find((s) => s.id === parseInt(node.id, 10))?.position;
      const nodePosition = node.computedPosition || position || { x: 0, y: 0 };
      const { x, y } = nodePosition;
      saveStatus.value = 'unsaved';
      updateSaveMessage();
      await store.dispatch('updateStagePosition', { id: node.id, x, y });
      saveNodePosition();
    }

    const positionedNodes = computed(() => {
      const nodes = generatePositionedNodes(stages.value);
      const special = createSpecialNode('from_any', { x: 600, y: -200 }, 'purple', translate('COM_WORKFLOW_GRAPH_FROM_ANY'), selectStage, false);
      return [...nodes.map((n) => ({
        ...n,
        data: {
          ...n.data,
          isSelected: selectedStage.value === parseInt(n.id, 10),
          onSelect: () => selectStage(n.id),
          onEscape: () => clearSelection(),
          onEdit: () => editStage(n.id),
          onDelete: () => showDeleteModal('stage', n.id),
        },
      })), special];
    });

    const routingEdges = computed(() => transitions.value.map((transition) => ({
      id: String(transition.id),
      source: transition.from_stage_id === -1 ? 'from_any' : String(transition.from_stage_id),
      target: String(transition.to_stage_id),
      title: transition.title,
    })));

    /**
     * Routes of all transitions, recomputed whenever a stage moves or changes size:
     * every line gets its own place on the side of a box and its own lane,
     * so no two lines coincide. Edges without a route (stage not measured yet)
     * fall back to CustomEdge's own path.
     */
    const routes = computed(() => {
      const rects = new Map();
      getNodes.value.forEach((node) => {
        const width = node.dimensions?.width;
        const height = node.dimensions?.height;
        if (!width || !height) return;
        const position = node.computedPosition || node.position;
        rects.set(String(node.id), {
          x: position.x, y: position.y, w: width, h: height,
        });
      });
      const result = {};
      routeEdges(rects, routingEdges.value, {
        labelSize, rtl: document.documentElement.dir === 'rtl', keepClear: ['from_any'],
      }).forEach((route) => {
        result[route.id] = route;
      });
      return result;
    });
    provide('workflowRoutes', routes);

    const STAGES_PER_ROW_KEY = 'joomla.workflowGraph.stagesPerRow';
    // the user's own choice, remembered in this browser; otherwise 3
    const stagesPerRow = ref(Math.min(6, Math.max(1, parseInt(window.localStorage?.getItem(STAGES_PER_ROW_KEY), 10) || 3)));
    watch(stagesPerRow, (value) => window.localStorage?.setItem(STAGES_PER_ROW_KEY, String(value)));
    // The explanation of the per-row choice: shown on hover and focus, hidden again with Escape.
    const perRowTip = ref(false);
    const arranging = ref(false);
    const cancellable = ref(false);
    let layoutWorker = null;
    let cancelArrange = null;

    function stopLayoutWorker() {
      if (layoutWorker) layoutWorker.terminate();
      layoutWorker = null;
      cancelArrange = null;
      cancellable.value = false;
    }
    onUnmounted(stopLayoutWorker);

    /**
     * Run the arrange job in the layout worker, off the page's main thread, so the
     * editor stays responsive and the search can be cancelled. Resolves with the
     * result, or with null when cancelled; rejects when there is no worker or it fails.
     */
    function arrangeInWorker(job, onProgress) {
      const { layoutWorkerUrl } = Joomla.getOptions('com_workflow', {});
      if (!layoutWorkerUrl || typeof Worker === 'undefined') {
        return Promise.reject(new Error('No layout worker available'));
      }
      return new Promise((resolve, reject) => {
        try {
          layoutWorker = new Worker(layoutWorkerUrl);
        } catch (error) {
          reject(error);
          return;
        }
        cancelArrange = () => {
          stopLayoutWorker();
          resolve(null);
        };
        cancellable.value = true;
        layoutWorker.addEventListener('message', ({ data }) => {
          if (data.type === 'progress') {
            onProgress(data);
            return;
          }
          stopLayoutWorker();
          if (data.type === 'done') resolve(data);
          else reject(new Error(data.message));
        });
        layoutWorker.addEventListener('error', (event) => {
          event.preventDefault();
          stopLayoutWorker();
          reject(new Error(event.message || 'The layout worker failed'));
        });
        layoutWorker.postMessage({ job });
      });
    }

    function cancelArrangeStages() {
      if (cancelArrange) cancelArrange();
    }

    /**
     * Arrange the stages with as few crossings as possible, in reading order:
     * one column (1 stage per row), or a grid of at most stagesPerRow columns.
     * While the search runs, the canvas shows the best drawing so far; Cancel puts
     * the stages back where they were. Positions are saved only at the end.
     * initial: arranging a workflow that is opened for the first time; its positions
     * are saved only when the user may save them.
     */
    async function arrangeStages(initial = false) {
      const measured = getNodes.value.filter((node) => node.id !== 'from_any' && node.dimensions?.width);
      if (measured.length < 2 || arranging.value) return;
      arranging.value = true;
      const ids = new Set(measured.map((node) => String(node.id)));
      const original = measured.map((node) => ({ id: String(node.id), x: node.position.x, y: node.position.y }));
      const defaultStage = stages.value.find((stage) => stage.default);
      const fromAny = getNodes.value.find((node) => node.id === 'from_any');
      const origin = fromAny ? fromAny.position.y + 200 : 0;
      const job = {
        nodes: measured.map((node) => ({ id: String(node.id), width: node.dimensions.width, height: node.dimensions.height })),
        edges: routingEdges.value.filter((edge) => ids.has(edge.source) && ids.has(edge.target)),
        roots: defaultStage ? [String(defaultStage.id)] : [],
        perRow: stagesPerRow.value,
        // a right-to-left language reads the workflow from the right
        rtl: document.documentElement.dir === 'rtl',
      };
      const place = (positions) => Promise.all(Object.entries(positions).map(([id, position]) => store.dispatch('updateStagePosition', {
        id, x: position.x + 100, y: position.y + origin,
      })));
      const restore = () => Promise.all(original.map((position) => store.dispatch('updateStagePosition', position)));

      const key = jobKey(job);
      const { workflowId } = store.state;

      try {
        // an arrangement found earlier for exactly this graph, these sizes and this
        // number of stages per row; if the server does not answer quickly, search
        const stored = await Promise.race([
          workflowGraphApi.getArrangedLayout(workflowId, key).catch(() => null),
          new Promise((resolve) => { setTimeout(() => resolve(null), 3000); }),
        ]);
        const complete = stored && job.nodes.every((node) => stored[node.id]);

        let result = complete ? { positions: stored } : null;
        if (!result) {
          try {
            result = await arrangeInWorker(job, (progress) => place(progress.positions));
          } catch (workerError) {
            // No worker (an old browser, or blocked by the site's security policy):
            // run the search here; the page waits until it is done.
            await restore();
            await new Promise((resolve) => { setTimeout(resolve, 30); });
            result = arrangeLayout(job);
          }
          if (!result) {
            await restore();
            announce(liveRegion.value, translate('COM_WORKFLOW_GRAPH_ARRANGE_CANCELLED'));
            return;
          }
          // for the next time; a failure only means searching again then
          workflowGraphApi.storeArrangedLayout(workflowId, key, result.positions).catch(() => {});
        }
        await place(result.positions);
        if (!initial || Joomla.getOptions('com_workflow', {}).canSavePositions) {
          saveStatus.value = 'unsaved';
          updateSaveMessage();
          saveNodePosition();
        }
        announce(liveRegion.value, translate(complete ? 'COM_WORKFLOW_GRAPH_STAGES_ARRANGED_STORED' : 'COM_WORKFLOW_GRAPH_STAGES_ARRANGED'));
        await nextTick();
        fitView({ padding: 0.4, duration: 300 });
      } catch (error) {
        await restore();
        notifications.error(translate('COM_WORKFLOW_GRAPH_ARRANGE_FAILED'));
      } finally {
        stopLayoutWorker();
        arranging.value = false;
      }
    }

    // A workflow whose stages have no stored positions yet (it is opened for the
    // first time) is arranged as soon as all its stages are measured
    let arrangedOnOpen = false;
    const allMeasured = computed(() => {
      const nodes = getNodes.value.filter((node) => node.id !== 'from_any');
      return nodes.length > 1 && nodes.every((node) => node.dimensions?.width);
    });
    watch([allMeasured, loading], () => {
      if (arrangedOnOpen || loading.value || !allMeasured.value || !store.state.unarranged) return;
      arrangedOnOpen = true;
      store.commit('SET_UNARRANGED', false);
      arrangeStages(true);
    }, { immediate: true });

    const styledEdges = computed(() => generateStyledEdges(transitions.value, {
      selectedId: selectedTransition.value,
    }).map((edge) => ({
      ...edge,
      data: {
        ...edge.data,
        onSelect: () => selectTransition(edge.id),
        onEscape: () => clearSelection(),
        onDelete: () => showDeleteModal('transition', edge.id),
        onEdit: () => editTransition(edge.id),
      },
    })));
    onMounted(() => {
      // Initialize accessibility fixer
      accessibilityFixer.value = new AccessibilityFixer();
      accessibilityFixer.value.init();

      const detach = setupGlobalShortcuts({
        addStage,
        addTransition,
        editItem: () => {
          if (selectedStage.value) editStage(selectedStage.value);
          else if (selectedTransition.value) editTransition(selectedTransition.value);
        },
        deleteItem: () => {
          if (selectedStage.value) showDeleteModal('stage', selectedStage.value);
          else if (selectedTransition.value) showDeleteModal('transition', selectedTransition.value);
        },
        clearSelection,
        zoomIn,
        zoomOut,
        fitView,
        viewport,
        state: {
          selectedStage,
          selectedTransition,
          isTransitionMode,
          currentFocusMode,
          liveRegion: liveRegion.value,
        },
        setSaveStatus: (val) => { saveStatus.value = val; },
        updateSaveMessage,
        saveNodePosition,
        store,
      });
      onUnmounted(() => {
        detach();
        if (accessibilityFixer.value) {
          accessibilityFixer.value.destroy();
        }
      });
    });

    let isRestoringViewport = false;
    watch([loading, error], () => {
      setTimeout(() => {
        if (loading.value || error.value) return;
        const { panX, panY, zoom } = store.getters.canvas ?? {};

        if (
          typeof panX === 'number' && !Number.isNaN(panX)
          && typeof panY === 'number' && !Number.isNaN(panY)
          && typeof zoom === 'number' && !Number.isNaN(zoom)
        ) {
          isRestoringViewport = true;
          Promise.resolve()
            .then(() => setViewport({ x: panX, y: panY, zoom }))
            .finally(() => {
              isRestoringViewport = false;
            });
        } else {
          fitView({ padding: 0.4, duration: 300 });
        }
      }, 0);
    }, { immediate: true });

    onViewportChange(({ x, y, zoom }) => {
      if (isRestoringViewport) {
        return;
      }

      if ([x, y, zoom].some((v) => typeof v !== 'number' || Number.isNaN(v))) {
        return;
      }
      store.dispatch('updateCanvasViewport', { panX: x, panY: y, zoom });
    });

    return {
      loading,
      error,
      showMiniMap,
      workflow,
      stages,
      positionedNodes,
      styledEdges,
      liveRegion,
      handleConnect,
      selectEdge,
      handleDeleteConfirm,
      addStage,
      addTransition,
      clearSelection,
      handleNodeDragStop,
      arrangeStages,
      cancelArrangeStages,
      stagesPerRow,
      perRowTip,
      arranging,
      cancellable,
    };
  },
};
</script>
