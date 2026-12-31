/**
 * Yjs and its helpers.
 *
 * @package    mod_collabspace
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Y from 'yjs';
import * as awareness from 'y-protocols/awareness';
import * as encoding from 'lib0/encoding';
import * as decoding from 'lib0/decoding';

const lib = (window.modCollabspaceLib = window.modCollabspaceLib || {});
lib.core = {Y, awareness, encoding, decoding};
