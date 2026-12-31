/**
 * TipTap editor and the extensions of the document mode.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as core from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import {TableKit} from '@tiptap/extension-table';
import {TaskItem, TaskList} from '@tiptap/extension-list';
import {Mathematics, migrateMathStrings} from '@tiptap/extension-mathematics';
import Mention from '@tiptap/extension-mention';
import Image from '@tiptap/extension-image';
import Highlight from '@tiptap/extension-highlight';
import TextAlign from '@tiptap/extension-text-align';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import {Placeholder} from '@tiptap/extensions';
import * as state from '@tiptap/pm/state';
import * as view from '@tiptap/pm/view';
import * as model from '@tiptap/pm/model';
import * as transform from '@tiptap/pm/transform';
import * as ysync from '@tiptap/y-tiptap';
import katex from 'katex';
import 'katex/dist/katex.css';

const lib = (window.modCollabspaceLib = window.modCollabspaceLib || {});
lib.doc = {core, StarterKit, TableKit, TaskItem, TaskList, Mathematics, migrateMathStrings, Mention, Image, Highlight, TextAlign,
    Subscript, Superscript, Placeholder, state, view, model, transform, ysync, katex};
