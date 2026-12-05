import menu from './menu';

// The "Put it on" picker on a check-in line: a dropdown with the places this
// part or its type already use, a box for a scanned shelf label, and room,
// shelf and container lists built from the site's layout. Choosing a room
// with no shelf puts the stock straight in the room.
export default (tree) => ({
    ...menu(),
    tree,
    room: '',
    shelf: '',
    container: '',

    get chosenRoom() {
        return this.tree.find((room) => String(room.id) === String(this.room));
    },

    get shelves() {
        return this.chosenRoom?.shelves ?? [];
    },

    get containers() {
        return this.shelves.find((shelf) => shelf.token === this.shelf)?.containers ?? [];
    },

    get chosen() {
        return this.container || this.shelf || this.chosenRoom?.token || '';
    },

    get chosenLabel() {
        const container = this.containers.find((each) => each.token === this.container);
        const shelf = this.shelves.find((each) => each.token === this.shelf);

        if (container || shelf) {
            return 'Put on ' + (container ?? shelf).code;
        }

        return this.chosenRoom ? 'Put in ' + this.chosenRoom.name : 'Choose a room';
    },

    pickRoom() {
        this.shelf = '';
        this.container = '';
    },

    pickShelf() {
        this.container = '';
    },
});
