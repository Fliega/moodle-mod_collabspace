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
 * Pictures of a workspace.
 *
 * @module     mod_collabspace/media
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call, t, toast} from 'mod_collabspace/lib';

const TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
const WIDEST = 2400;

/**
 * Makes a large picture smaller.
 *
 * @param {Blob} file the picture
 * @return {Promise<Blob>}
 */
const shrink = async file => {
    const picture = await createImageBitmap(file);
    const scale = Math.min(1, WIDEST / Math.max(picture.width, picture.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(picture.width * scale);
    canvas.height = Math.round(picture.height * scale);
    canvas.getContext('2d').drawImage(picture, 0, 0, canvas.width, canvas.height);
    const smaller = await new Promise(resolve =>
        canvas.toBlob(resolve, file.type === 'image/png' ? 'image/webp' : 'image/jpeg', 0.88)
    );
    return smaller && smaller.size < file.size ? smaller : file;
};

/**
 * Reads a file as base64.
 *
 * @param {Blob} blob the file
 * @return {Promise<string>} data address
 */
export const readAddress = blob =>
    new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(blob);
    });

/**
 * Uploads a picture.
 *
 * @param {object} config values of the page
 * @param {Blob} file the picture
 * @param {boolean} [quiet] true to say nothing about an outage, for a picture that is sent again
 * @return {Promise<string|null|boolean>} name of the picture in the workspace, false if it is refused, null if it can be sent again
 */
export const uploadPicture = async(config, file, quiet = false) => {
    if (!TYPES.includes(file.type)) {
        toast(t('picture_type'), 'warning');
        return false;
    }
    let blob = file;
    if (file.type !== 'image/gif' && file.size > 400000) {
        try {
            blob = await shrink(file);
        } catch (error) {
            toast(t('picture_type'), 'warning');
            return false;
        }
    }
    if (blob.size > config.maxpicture) {
        toast(t('picture_large', Math.round(config.maxpicture / 1048576)), 'warning');
        return false;
    }
    const address = await readAddress(blob);
    try {
        const data = {roomid: config.room, data: address.split(',')[1]};
        return (await call('mod_collabspace_upload_media', data, {timeout: 120000})).file;
    } catch (error) {
        if (error.kind === 'refused' || !quiet) {
            toast(error.message, 'danger');
        }
        return error.kind === 'refused' ? false : null;
    }
};
