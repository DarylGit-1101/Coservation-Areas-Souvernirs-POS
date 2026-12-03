import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'
import { requestPersistentStorage } from './sync/db'

const app = createApp(App)

app.use(createPinia())
app.use(router)

void requestPersistentStorage()

app.mount('#app')
