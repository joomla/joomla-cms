import { createApp } from 'vue';
import App from './components/app.vue';
import Event from './app/Event.es6';
import store from './store/store.es6';
import translate from './plugins/translate.es6';

// Register MediaManager namespace
window.MediaManager = window.MediaManager || {};
// Register the media manager event bus
window.MediaManager.Event = new Event();

// Delegate toolbar clicks via data attributes instead of inline handlers (CSP).
const toolbarEvents = ['onClickCreateFolder', 'onClickDelete', 'onClickUpload'];
document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-media-toolbar-event]');
  if (button && toolbarEvents.includes(button.dataset.mediaToolbarEvent)) {
    window.MediaManager.Event.fire(button.dataset.mediaToolbarEvent);
  }
});

// Create the Vue app instance
createApp(App).use(store).use(translate).mount('#com-media');
