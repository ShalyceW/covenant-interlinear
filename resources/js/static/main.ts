import './static.css';
import { createApp } from 'vue';
import { wordStudyLoaderKey } from '@/lib/wordStudy';
import App from './App.vue';
import { loadWordStudy } from './data';
import { startRouter } from './navigation';
import NotFound from './pages/NotFound.vue';
import { resolve } from './routes';

const app = createApp(App);
app.provide(wordStudyLoaderKey, loadWordStudy);
app.mount('#app');

void startRouter(resolve, NotFound);
