/**
 * Excalidraw and the part of React that shows it.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as React from 'react';
import {createRoot} from 'react-dom/client';
import * as excalidraw from '@excalidraw/excalidraw';
import '@excalidraw/excalidraw/index.css';

const lib = (window.modCollabspaceLib = window.modCollabspaceLib || {});
lib.board = {React, createRoot, excalidraw};
