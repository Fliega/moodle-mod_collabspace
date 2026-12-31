/**
 * CodeMirror 6 with the languages of the code lab.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {basicSetup} from 'codemirror';
import * as state from '@codemirror/state';
import * as view from '@codemirror/view';
import * as language from '@codemirror/language';
import * as commands from '@codemirror/commands';
import {python} from '@codemirror/lang-python';
import {javascript} from '@codemirror/lang-javascript';
import {sql} from '@codemirror/lang-sql';
import {html} from '@codemirror/lang-html';
import {css} from '@codemirror/lang-css';
import {stex} from '@codemirror/legacy-modes/mode/stex';
import {oneDark} from '@codemirror/theme-one-dark';
import {yCollab} from 'y-codemirror.next';

const lib = (window.modCollabspaceLib = window.modCollabspaceLib || {});
const latex = () => language.StreamLanguage.define(stex);
lib.code = {basicSetup, state, view, language, commands, languages: {python, javascript, sql, html, css, latex}, oneDark, yCollab};
