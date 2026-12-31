// Excalidraw and the part of React that shows it.
import * as React from 'react';
import {createRoot} from 'react-dom/client';
import * as excalidraw from '@excalidraw/excalidraw';
import '@excalidraw/excalidraw/index.css';

const lib = (window.modCollabspaceLib = window.modCollabspaceLib || {});
lib.board = {React, createRoot, excalidraw};
