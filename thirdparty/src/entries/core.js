// Yjs and its helpers.
import * as Y from 'yjs';
import * as awareness from 'y-protocols/awareness';
import * as encoding from 'lib0/encoding';
import * as decoding from 'lib0/decoding';

const lib = (window.modCollabspaceLib = window.modCollabspaceLib || {});
lib.core = {Y, awareness, encoding, decoding};
