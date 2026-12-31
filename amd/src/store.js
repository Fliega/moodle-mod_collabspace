// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Keeps changes in the browser until the server has them. They survive an outage, a crash and a closed page.
 *
 * @module     mod_collabspace/store
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const NAME = 'mod_collabspace';

/**
 * Opens the database of the browser.
 *
 * @return {Promise<IDBDatabase>}
 */
const open = () =>
    new Promise((resolve, reject) => {
        const request = window.indexedDB.open(NAME, 1);
        request.onupgradeneeded = () => request.result.createObjectStore('unsaved');
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
        request.onblocked = () => reject(new Error('blocked'));
    });

/** Unsaved changes of one person in one workspace. */
export default class Store {
    /**
     * Constructor.
     *
     * @param {string} site address of the site
     * @param {number} user the person
     * @param {number} room the workspace
     * @param {number} client id of this page
     */
    constructor(site, user, room, client) {
        this.prefix = `${site}|${user}|${room}|`;
        this.key = this.prefix + client;
        this.database = null;
    }

    /**
     * Does something with the table. A browser that does not allow a database only loses the protection against a crash.
     *
     * @param {string} mode readonly or readwrite
     * @param {Function} work gets the table, returns a request
     * @return {Promise<*>} null if it did not work
     */
    async use(mode, work) {
        try {
            this.database = this.database || (await open());
            return await new Promise((resolve, reject) => {
                const transaction = this.database.transaction('unsaved', mode);
                const request = work(transaction.objectStore('unsaved'));
                transaction.oncomplete = () => resolve(request.result);
                transaction.onerror = () => reject(transaction.error);
                transaction.onabort = () => reject(transaction.error);
            });
        } catch (error) {
            return null;
        }
    }

    /**
     * Changes that pages before this one could not save.
     *
     * @return {Promise<Array>} key and bytes of each
     */
    async left() {
        const range = IDBKeyRange.bound(this.prefix, this.prefix + '\uffff');
        const keys = (await this.use('readonly', table => table.getAllKeys(range))) || [];
        const values = (await this.use('readonly', table => table.getAll(range))) || [];
        return keys.map((key, i) => ({key, bytes: values[i]})).filter(entry => entry.bytes);
    }

    /**
     * Keeps the unsaved changes of this page.
     *
     * @param {Uint8Array} bytes all of them
     * @return {Promise}
     */
    keep(bytes) {
        return this.use('readwrite', table => table.put(bytes, this.key));
    }

    /**
     * Forgets changes.
     *
     * @param {string} [key] key of an earlier page
     * @return {Promise}
     */
    forget(key = this.key) {
        return this.use('readwrite', table => table.delete(key));
    }
}
