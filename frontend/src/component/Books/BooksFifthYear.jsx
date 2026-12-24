import React from "react";
import BooksYearLayout from "./BooksYearLayout";

const BooksFifthYear = () => (
  <BooksYearLayout
    yearLabel="Fifth Year"
    year={5}
    currentPath="/BooksFifthYear"
    handoutsPath="/HandoutsFifthYear"
  />
);

export default BooksFifthYear;
