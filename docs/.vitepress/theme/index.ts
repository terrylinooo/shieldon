import DefaultTheme from 'vitepress/theme';
import type { Theme } from 'vitepress';
import ShieldonHome from './ShieldonHome.vue';
import './style.css';

export default {
  extends: DefaultTheme,
  enhanceApp({ app }) {
    app.component('ShieldonHome', ShieldonHome);
  },
} satisfies Theme;
