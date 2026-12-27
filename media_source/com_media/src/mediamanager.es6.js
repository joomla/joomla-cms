import { createApp } from 'vue';
import App from './components/app.vue';
import Event from './app/Event.es6';
import store from './store/store.es6';
import translate from './plugins/translate.es6';

// Register MediaManager namespace
window.MediaManager = window.MediaManager || {};
// Register the media manager event bus
window.MediaManager.Event = new Event();

// The toolbar buttons carry a data-media-toolbar-event attribute
// instead of an inline onclick handler, which a Content Security
// Policy without 'unsafe-inline' in script-src would block.
// Delegate their clicks here and fire the same event on the
// media manager event bus as the inline handlers did.
const toolbarEvents = ['onClickCreateFolder', 'onClickDelete', 'onClickUpload'];
document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-media-toolbar-event]');
  if (button && toolbarEvents.includes(button.dataset.mediaToolbarEvent)) {
    window.MediaManager.Event.fire(button.dataset.mediaToolbarEvent);
  }
});

// Create the Vue app instance
createApp(App).use(store).use(translate).mount('#com-media');
